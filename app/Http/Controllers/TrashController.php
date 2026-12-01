<?php

namespace App\Http\Controllers;

use App\Models\TrashItem;
use App\Services\Crm\Trash;
use App\Support\RecordVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The 30-day trash for contacts, companies and deals. A person sees, restores and removes what they could have deleted themselves (what they
 * created or own); managers and above see everything. A viewer has no access.
 */
class TrashController extends Controller
{
    public function index(Request $request, RecordVisibility $visibility): View
    {
        $items = $this->visibleTo($request, $visibility)->orderByDesc('deleted_at')->orderByDesc('id')->paginate(\App\Support\Paging::size())->withQueryString();

        return view('trash.index', ['items' => $items, 'days' => TrashItem::DAYS]);
    }

    public function restore(Request $request, TrashItem $trashItem, Trash $trash, RecordVisibility $visibility): RedirectResponse
    {
        abort_unless($visibility->canDelete($trashItem, $request->user()), 403);

        $title = $trash->restore($trashItem, $request->user());
        $where = ['contact' => 'contacts.index', 'company' => 'companies.index', 'deal' => 'deals.index'][$trashItem->kind] ?? 'trash.index';

        return redirect()->route($where)->with('status', __('":title" is back.', ['title' => $title]));
    }

    public function destroy(Request $request, TrashItem $trashItem, Trash $trash, RecordVisibility $visibility): RedirectResponse
    {
        abort_unless($visibility->canDelete($trashItem, $request->user()), 403);
        $trash->purge($trashItem, $request->user());

        return redirect()->route('trash.index')->with('status', __('Removed for good.'));
    }

    /** Everything for managers and above; otherwise only what the person created or owns. */
    private function visibleTo(Request $request, RecordVisibility $visibility)
    {
        $user = $request->user();
        $query = TrashItem::query()->where('expires_at', '>', now());
        if ($visibility->canDelete(new TrashItem(['created_by' => -1, 'owner_id' => null]), $user)) {
            return $query;   // the role itself allows deleting anything
        }
        $ownerId = $visibility->ownerId($user);

        return $query->where(fn ($q) => $q->where('created_by', $user->id)->when($ownerId, fn ($w) => $w->orWhere('owner_id', $ownerId)));
    }
}
