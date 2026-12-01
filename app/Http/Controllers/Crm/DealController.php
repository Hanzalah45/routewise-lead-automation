<?php

namespace App\Http\Controllers\Crm;

use App\Actions\Crm\DeleteCrmRecord;
use App\Actions\Crm\MoveDeal;
use App\Actions\Crm\SaveDeal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\DealRequest;
use App\Http\Requests\Crm\MoveDealRequest;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Owner;
use App\Models\PipelineStage;
use App\Queries\DealBoard;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DealController extends Controller
{
    public function __construct(private readonly PipelineProvisioner $pipelines) {}

    public function show(Deal $deal): View
    {
        $deal->load(['pipeline.stages', 'stage', 'contact' => fn ($q) => $q->visible(), 'company' => fn ($q) => $q->visible(), 'owner', 'activities.user']);

        return view('crm.deals.show', [
            'deal' => $deal,
            'amountSetBy' => $deal->amount_set_by ? \App\Models\User::find($deal->amount_set_by)?->name : null,
            'changes' => $deal->amountChanges()->with('user')->limit(15)->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $deal = new Deal(['currency' => 'USD']);
        if ($contact = Contact::visible()->where('uuid', (string) $request->query('contact'))->first()) {
            $deal->contact_id = $contact->id;
            $deal->company_id = $contact->company_id;
        }

        return view('crm.deals.form', $this->formData($deal));
    }

    public function store(DealRequest $request, SaveDeal $save): RedirectResponse
    {
        $deal = $save->handle($request->dealAttributes(), $request->user());

        return redirect()->route('deals.show', $deal)->with('status', __('Deal created.'));
    }

    public function edit(Deal $deal): View
    {
        return view('crm.deals.form', $this->formData($deal));
    }

    public function update(DealRequest $request, Deal $deal, SaveDeal $save): RedirectResponse
    {
        $save->handle($request->dealAttributes(), $request->user(), $deal);

        return redirect()->route('deals.show', $deal)->with('status', __('Deal updated.'));
    }

    public function move(MoveDealRequest $request, Deal $deal, MoveDeal $move): RedirectResponse
    {
        $stage = PipelineStage::findOrFail($request->validated('stage_id'));
        $already = $deal->stage_id === $stage->id;
        $reasonBefore = $deal->lost_reason;
        $move->handle($deal, $stage, $request->user(), $request->validated('lost_reason'));

        if ($already) {
            return back()->with('status', $deal->fresh()->lost_reason !== $reasonBefore ? __('Reason for losing updated.') : __('":name" is already in :name2.', ['name' => $deal->name, 'name2' => $stage->name]));
        }

        return back()->with('status', __('Moved ":name" to :name2.', ['name' => $deal->name, 'name2' => $stage->name]));
    }

    public function destroy(Request $request, Deal $deal, DeleteCrmRecord $delete): RedirectResponse
    {
        $item = $delete->handle($deal, $request->user());

        return redirect()->route('deals.index')->with('status', __('Deal deleted. It stays in the trash for 30 days.'))->with('undo_item', $item->id);
    }

    /** @return array<string,mixed> */
    private function formData(Deal $deal): array
    {
        // An existing deal can only move inside its own pipeline. A new deal may start in any pipeline: the form lists every stage, grouped by pipeline.
        $pipeline = $deal->exists ? $this->pipelines->resolve($deal->pipeline_id) : $this->pipelines->resolve(request()->query('pipeline'));

        return [
            'deal' => $deal, 'pipeline' => $pipeline, 'pipelines' => $deal->exists ? collect([$pipeline]) : $this->pipelines->all(), 'owners' => Owner::where(fn ($q) => $q->where('active', true)->orWhere('id', $deal->owner_id))->orderBy('name')->get(),
        ];
    }
}
