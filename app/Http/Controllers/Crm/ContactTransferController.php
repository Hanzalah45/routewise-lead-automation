<?php

namespace App\Http\Controllers\Crm;

use App\Actions\Crm\ImportContacts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\ImportContactsRequest;
use App\Models\AuditLog;
use App\Services\Crm\Native\ContactCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Contacts in and out as CSV. */
class ContactTransferController extends Controller
{
    public function form(): View
    {
        return view('crm.contacts.import', ['columns' => ContactCsv::COLUMNS, 'maxRows' => ContactCsv::MAX_ROWS]);
    }

    public function import(ImportContactsRequest $request, ImportContacts $import): RedirectResponse
    {
        $result = $import->handle($request->file('file'), $request->user());

        return redirect()->route('contacts.import')->with('import_result', $result);
    }

    public function export(Request $request, ContactCsv $csv): StreamedResponse
    {
        AuditLog::record('crm.contacts_exported', $request->user());

        return response()->streamDownload(function () use ($csv) {
            $out = fopen('php://output', 'w');
            $csv->export($out);
            fclose($out);
        }, 'contacts-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
