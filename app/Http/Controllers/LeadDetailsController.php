<?php

namespace App\Http\Controllers;

use App\Support\Say;
use App\Models\CustomField;
use App\Models\Lead;
use App\Services\Leads\CustomValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Saves the workspace's own fields on one lead. Anyone who can work the lead may. The history says which fields changed, never their values. */
class LeadDetailsController extends Controller
{
    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $fields = CustomField::orderBy('position')->orderBy('id')->get();
        $result = CustomValues::clean($fields, (array) $request->input('custom', []));
        if ($result['errors'] !== []) {
            return back()->withInput()->withErrors($result['errors'])->with('error', __('Not saved. :reset', ['reset' => reset($result['errors'])]));
        }

        $before = $lead->custom ?? [];
        $after = $result['values'];
        $changed = $fields->filter(fn (CustomField $f) => ($before[(string) $f->id] ?? null) !== ($after[(string) $f->id] ?? null))->pluck('name')->all();
        if ($changed === []) {
            return back()->with('status', __('Nothing changed.'));
        }
        $lead->forceFill(['custom' => $after === [] ? null : $after])->save();
        $lead->record('details_updated', Say::t(':user updated: :fields.', ['user' => $request->user()->name, 'fields' => implode(', ', $changed)]));

        return back()->with('status', __('Details saved.'));
    }
}
