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

    public function index(Request $request, DealBoard $board): View
    {
        $pipeline = $this->pipelines->ensureDefault();

        return view('crm.deals.index', [
            'pipeline' => $pipeline,
            'columns' => $board->columns($pipeline, $request->query('owner')),
            'owners' => Owner::orderBy('name')->get(),
        ]);
    }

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

        return redirect()->route('deals.show', $deal)->with('status', 'Deal created.');
    }

    public function edit(Deal $deal): View
    {
        return view('crm.deals.form', $this->formData($deal));
    }

    public function update(DealRequest $request, Deal $deal, SaveDeal $save): RedirectResponse
    {
        $save->handle($request->dealAttributes(), $request->user(), $deal);

        return redirect()->route('deals.show', $deal)->with('status', 'Deal updated.');
    }

    public function move(MoveDealRequest $request, Deal $deal, MoveDeal $move): RedirectResponse
    {
        $stage = PipelineStage::findOrFail($request->validated('stage_id'));
        $move->handle($deal, $stage, $request->user(), $request->validated('lost_reason'));

        return back()->with('status', "Moved to {$stage->name}.");
    }

    public function destroy(Request $request, Deal $deal, DeleteCrmRecord $delete): RedirectResponse
    {
        $delete->handle($deal, $request->user());

        return redirect()->route('deals.index')->with('status', 'Deal deleted.');
    }

    /** @return array<string,mixed> */
    private function formData(Deal $deal): array
    {
        $pipeline = $this->pipelines->ensureDefault();

        return [
            'deal' => $deal, 'pipeline' => $pipeline, 'owners' => Owner::where('active', true)->orderBy('name')->get(),
            'contacts' => Contact::visible()->orderByRaw('lower(coalesce(last_name, first_name, email))')->limit(500)->get(), 'companies' => Company::visible()->orderBy('name')->limit(500)->get(),
        ];
    }
}
