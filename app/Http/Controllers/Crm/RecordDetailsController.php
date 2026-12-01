<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Services\Leads\CustomValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Saves the workspace's own fields on one contact or deal. Anyone who can work CRM records may. The audit log names the fields that changed, never their values. */
class RecordDetailsController extends Controller
{
    public function contact(Request $request, Contact $contact): RedirectResponse
    {
        return $this->save($request, $contact, 'contact', $contact->fullName());
    }

    public function deal(Request $request, Deal $deal): RedirectResponse
    {
        return $this->save($request, $deal, 'deal', $deal->name);
    }

    private function save(Request $request, Contact|Deal $record, string $kind, string $title): RedirectResponse
    {
        $fields = CustomField::orderBy('position')->orderBy('id')->get();
        $result = CustomValues::clean($fields, (array) $request->input('custom', []));
        if ($result['errors'] !== []) {
            return back()->withInput()->withErrors($result['errors'])->with('error', __('Not saved. :reset', ['reset' => reset($result['errors'])]));
        }

        $before = $record->custom ?? [];
        $after = $result['values'];
        $changed = $fields->filter(fn (CustomField $f) => ($before[(string) $f->id] ?? null) !== ($after[(string) $f->id] ?? null))->pluck('name')->all();
        if ($changed === []) {
            return back()->with('status', __('Nothing changed.'));
        }
        $record->forceFill(['custom' => $after === [] ? null : $after])->save();
        AuditLog::record("crm.{$kind}_details_updated", $request->user(), $record, ['record' => $title, 'fields' => $changed]);

        return back()->with('status', __('Details saved.'));
    }
}
