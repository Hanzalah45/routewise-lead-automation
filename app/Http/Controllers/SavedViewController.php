<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SavedView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Saved views of the Leads list: a name for a set of filters, shared by the workspace. */
class SavedViewController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'min:2', 'max:40']], [], ['name' => 'view name']);
        $name = trim((string) preg_replace('/\s+/u', ' ', $request->input('name')));
        $params = SavedView::clean((array) $request->input('filters', []));

        if ($params === []) {
            return back()->with('error', __('Choose at least one filter first, then save the view.'));
        }
        if (SavedView::count() >= SavedView::MAX_PER_WORKSPACE) {
            return back()->with('error', __('You have :max_per_workspace saved views already. Delete one you no longer use.', ['max_per_workspace' => SavedView::MAX_PER_WORKSPACE]));
        }
        if (SavedView::whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            throw ValidationException::withMessages(['name' => 'You already have a view with this name.']);
        }
        $view = SavedView::create(['name' => $name, 'params' => $params, 'created_by' => $request->user()->name]);
        AuditLog::record('view.created', $request->user(), null, ['name' => $view->name]);

        return redirect()->route('leads.list', $params)->with('status', __('View ":name" saved. It is in the row above the filters.', ['name' => $view->name]));
    }

    public function destroy(Request $request, SavedView $savedView): RedirectResponse
    {
        AuditLog::record('view.deleted', $request->user(), null, ['name' => $savedView->name]);
        $savedView->delete();

        return redirect()->route('leads.list')->with('status', __('View ":name" deleted. The leads are not affected.', ['name' => $savedView->name]));
    }
}
