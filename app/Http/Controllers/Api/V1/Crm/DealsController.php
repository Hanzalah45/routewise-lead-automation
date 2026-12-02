<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Actions\Crm\AddActivity;
use App\Actions\Crm\DeleteCrmRecord;
use App\Actions\Crm\MoveDeal;
use App\Actions\Crm\SaveDeal;
use App\Http\Api\PresentCrm;
use App\Http\Requests\Crm\MoveDealRequest;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Tag;
use App\Queries\DealBoard;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Deals and the pipelines they move through. Amounts are decimal strings per currency and are never converted. */
class DealsController extends CrmApiController
{
    public function pipelines(PipelineProvisioner $pipelines): JsonResponse
    {
        return $this->many($pipelines->all()->map([PresentCrm::class, 'pipeline']));
    }

    public function board(Request $request, Pipeline $pipeline, DealBoard $board): JsonResponse
    {
        $data = $request->validate(['owner' => ['nullable', 'string', 'max:20'], 'limit' => ['nullable', 'integer', 'min:1', 'max:'.DealBoard::MAX]]);
        $limits = isset($data['limit']) ? $pipeline->stages->mapWithKeys(fn ($s) => [$s->id => (int) $data['limit']])->all() : [];

        return $this->many($board->columns($pipeline, $data['owner'] ?? null, $limits)->map(fn (array $column) => [
            'stage' => PresentCrm::stage($column['stage']),
            'count' => $column['count'], 'unvalued' => $column['unvalued'],
            'totals' => PresentCrm::money($column['totals']), 'weighted' => PresentCrm::money($column['weighted']),
            'deals' => $column['deals']->load($this->relations())->map([PresentCrm::class, 'deal'])->all(),
        ]));
    }

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'pipeline' => ['nullable', 'integer'], 'stage' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(PipelineStage::KINDS)],
            'owner' => ['nullable', 'string', 'max:20'], 'contact' => ['nullable', 'string', 'max:36'], 'company' => ['nullable', 'string', 'max:36'], 'tag' => ['nullable', 'string', 'max:60'],
        ]);
        $query = Deal::visible()->with($this->relations())
            ->when($f['q'] ?? null, fn ($q, $term) => Like::any($q, ['name'], trim($term)))
            ->when($f['pipeline'] ?? null, fn ($q, $id) => $q->where('pipeline_id', $id))
            ->when($f['stage'] ?? null, fn ($q, $id) => $q->where('stage_id', $id))
            ->when($f['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($f['owner'] ?? null, fn ($q, $owner) => $owner === 'none' ? $q->whereNull('owner_id') : $q->where('owner_id', $owner))
            ->when($f['contact'] ?? null, fn ($q, $uuid) => $q->whereHas('contact', fn ($c) => $c->visible()->where('contacts.uuid', $uuid)))
            ->when($f['company'] ?? null, fn ($q, $uuid) => $q->whereHas('company', fn ($c) => $c->visible()->where('companies.uuid', $uuid)))
            ->when($f['tag'] ?? null, fn ($q, $tag) => $q->whereHas('tags', fn ($t) => $t->where('tags.slug', Tag::slugOf($tag))))
            ->orderByDesc('id');

        return $this->page($request, $query, [PresentCrm::class, 'deal']);
    }

    public function show(Deal $deal): JsonResponse
    {
        return $this->one($this->full($deal));
    }

    public function store(ApiDealRequest $request, SaveDeal $save): JsonResponse
    {
        return $this->created($this->full($save->handle($request->dealAttributes(), $request->user())));
    }

    public function update(ApiDealRequest $request, Deal $deal, SaveDeal $save): JsonResponse
    {
        // A refused stage (another pipeline's) must not leave the other changes half saved.
        DB::transaction(fn () => $save->handle($request->dealAttributes(), $request->user(), $deal));

        return $this->show($deal);
    }

    public function move(MoveDealRequest $request, Deal $deal, MoveDeal $move): JsonResponse
    {
        $move->handle($deal, PipelineStage::findOrFail($request->validated('stage_id')), $request->user(), $request->validated('lost_reason'));

        return $this->show($deal);
    }

    public function destroy(Request $request, Deal $deal, DeleteCrmRecord $delete): JsonResponse
    {
        $item = $delete->handle($deal, $request->user());

        return $this->one(['ok' => true, 'message' => 'Deal deleted. It stays in the trash for 30 days.', 'trash_id' => $item->id]);
    }

    public function activities(Request $request, Deal $deal): JsonResponse
    {
        return $this->page($request, $deal->activities()->with('user'), [PresentCrm::class, 'activity']);
    }

    public function addActivity(ApiActivityRequest $request, Deal $deal, AddActivity $add): JsonResponse
    {
        return $this->created(PresentCrm::activity($add->handle($deal, $request->user(), $request->validated())->refresh()->load('user')));
    }

    /** One deal with the workspace's own fields and the latest changes of its amount. */
    private function full(Deal $deal): array
    {
        $deal->refresh()->load($this->relations());

        return PresentCrm::deal($deal) + [
            'details' => PresentCrm::details(CustomField::orderBy('position')->orderBy('id')->get(), $deal->custom),
            'amount_history' => $deal->amountChanges()->with('user')->limit(15)->get()->map([PresentCrm::class, 'amountChange'])->all(),
        ];
    }

    /** The linked contact and company are named only when the person may read them. */
    private function relations(): array
    {
        return ['pipeline', 'stage', 'owner', 'tags', 'contact' => fn ($q) => $q->visible(), 'company' => fn ($q) => $q->visible()];
    }
}
