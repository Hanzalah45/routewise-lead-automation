<?php

namespace App\Http\Controllers;

use App\Actions\Leads\StartLeadImport;
use App\Http\Requests\Leads\MapLeadImportRequest;
use App\Http\Requests\Leads\UploadLeadImportRequest;
use App\Jobs\ProcessLeadImport;
use App\Models\LeadImport;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Services\Leads\Import\LeadImportAnalyzer;
use App\Services\Leads\Import\LeadImportReader;
use App\Services\Leads\Import\LeadImportRunner;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Importing leads from a file in four steps: upload, choose the columns, review, run. HTTP only; the work is in the actions and services. */
class LeadImportController extends Controller
{
    /** Files up to this many rows run straight away; larger ones go to the queue and need a worker. */
    private const RUN_NOW_LIMIT = 500;

    public function index(): View
    {
        return view('leads.import.index', [
            'imports' => \App\Support\Paging::guard(LeadImport::visible()->with('user')->latest('id')->paginate(\App\Support\Paging::size())->withQueryString()),
            'owners' => Owner::orderBy('name')->get(),
            'sources' => LeadSource::where('kind', 'webhook')->orderBy('name')->get(),
            'maxRows' => LeadImportReader::MAX_ROWS,
        ]);
    }

    public function store(UploadLeadImportRequest $request, StartLeadImport $start): RedirectResponse
    {
        $import = $start->handle($request->file('file'), $request->user());

        return redirect()->route('leads.import.map', $import);
    }

    public function map(LeadImport $import, LeadImportReader $reader): View|RedirectResponse
    {
        if (! in_array($import->status, ['uploaded', 'mapped'], true)) {
            return redirect()->route('leads.import.show', $import);
        }

        return view('leads.import.map', [
            'import' => $import,
            'preview' => collect($reader->rows(Storage::disk('local')->path($import->path)))->take(4),
            'owners' => Owner::where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function saveMapping(MapLeadImportRequest $request, LeadImport $import, LeadImportAnalyzer $analyzer): RedirectResponse
    {
        abort_unless(in_array($import->status, ['uploaded', 'mapped'], true), 404);

        $import->forceFill([
            'mapping' => $request->mapping(),
            'options' => ['duplicates' => $request->validated('duplicates'), 'owner_id' => $request->validated('owner_id'), 'temperature' => $request->validated('temperature'), 'start_clock' => $request->boolean('start_clock')],
            'status' => 'mapped',
        ])->save();
        $import->forceFill(['analysis' => $analyzer->analyse($import)])->save();

        return redirect()->route('leads.import.review', $import);
    }

    public function review(LeadImport $import): View|RedirectResponse
    {
        if ($import->status !== 'mapped') {
            return redirect()->route('leads.import.show', $import);
        }

        return view('leads.import.review', ['import' => $import, 'analysis' => $import->analysis, 'owner' => $import->options['owner_id'] ?? null ? Owner::find($import->options['owner_id']) : null]);
    }

    public function confirm(LeadImport $import, LeadImportRunner $runner, CurrentWorkspace $workspace): RedirectResponse
    {
        abort_unless($import->status === 'mapped', 404);

        if ($import->total_rows <= self::RUN_NOW_LIMIT) {
            try {
                $runner->run($import);
            } catch (\Throwable $e) {
                report($e);
                $runner->fail($import, 'The import stopped unexpectedly. Leads saved before it stopped are kept; run the file again and rows already saved are not created twice.');
            }
        } else {
            $import->forceFill(['status' => 'queued'])->save();
            // Where no background worker runs (queue driver "sync"), the job runs inside this request: give it room, and never leave the file "running" forever if it dies.
            if (config('queue.default') === 'sync') {
                @set_time_limit(600);
                ignore_user_abort(true);
            }
            try {
                ProcessLeadImport::dispatch($import->id, $workspace->id());
            } catch (\Throwable $e) {
                report($e);
                $runner->fail($import->refresh(), 'The import stopped unexpectedly. Leads saved before it stopped are kept; run the file again and rows already saved are not created twice.');
            }
        }

        return redirect()->route('leads.import.show', $import);
    }

    public function show(LeadImport $import): View|RedirectResponse
    {
        return match ($import->status) {
            'uploaded' => redirect()->route('leads.import.map', $import),
            'mapped' => redirect()->route('leads.import.review', $import),
            default => view('leads.import.show', ['import' => $import->load('user')]),
        };
    }

    /** The rows that were skipped or failed, with the reason, as a file the person can fix and import again. */
    public function problems(LeadImport $import): StreamedResponse
    {
        abort_unless($import->errors_path && Storage::disk('local')->exists($import->errors_path), 404);

        return Storage::disk('local')->download($import->errors_path, 'import-problems-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
