<?php

namespace App\Http\Controllers;

use App\Http\Requests\Leads\LeadFilterRequest;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Queries\LeadListQuery;
use Illuminate\View\View;

/**
 * Every lead, searchable and filterable. Same query, same visibility rules and same filters as the classic leads page; a new screen on top.
 */
class LeadsListController extends Controller
{
    public function __invoke(LeadFilterRequest $request, LeadListQuery $list): View
    {
        $counts = $list->statusCounts();

        return view('leads-list', [
            'leads' => $list->page($request->validated()),
            'counts' => $counts,
            'total' => $counts->sum(),
            'accessRestricted' => app(\App\Support\RecordVisibility::class)->restricted(),
            'unlinked' => app(\App\Support\RecordVisibility::class)->restricted() && ! app(\App\Support\RecordVisibility::class)->ownerId(),
            'attention' => $list->attention($counts),
            'sources' => LeadSource::orderBy('name')->get(),
            'owners' => Owner::orderBy('name')->get(),
            'tags' => \App\Models\Tag::orderBy('name')->pluck('name'),
            'customFields' => \App\Models\CustomField::orderBy('position')->orderBy('id')->get(),
            'views' => \App\Models\SavedView::orderBy('name')->get(),
            'canAct' => $request->user()->canAct(),
            'canExport' => $request->user()->can('export'),
            'canReassign' => app(\App\Support\RecordVisibility::class)->canReassign($request->user()) && $request->user()->canAct(),
        ]);
    }
}
