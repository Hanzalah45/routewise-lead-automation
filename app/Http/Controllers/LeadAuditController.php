<?php

namespace App\Http\Controllers;

use App\Exceptions\RuleViolation;
use App\Services\Leads\Import\LeadImportReader;
use App\Services\Leads\Import\XlsxToCsv;
use App\Services\Leads\ReplyAudit;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** "How fast does your team reply?": upload a file of past leads, choose two date columns, read the result. Nothing becomes a lead. */
class LeadAuditController extends Controller
{
    public function __construct(private readonly CurrentWorkspace $workspace) {}

    public function index(): View
    {
        return view('leads.audit.index', ['maxRows' => ReplyAudit::MAX_ROWS]);
    }

    public function store(Request $request, LeadImportReader $reader): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:2048']], [
            'file.required' => __('Choose a file first.'),
            'file.mimes' => __('Upload a .csv or .xlsx file.'),
            'file.max' => __('The file is larger than 2 MB. Split it into smaller files.'),
        ]);

        $dir = 'reply-audits/'.$this->workspace->id();
        $disk = Storage::disk('local');
        $disk->makeDirectory($dir);
        foreach ($disk->files($dir) as $old) {
            if ($disk->lastModified($old) < now()->subDay()->getTimestamp()) {
                $disk->delete($old);   // a file is kept for a day, only so the columns can be changed
            }
        }

        $file = $request->file('file');
        $uuid = (string) Str::uuid();
        $path = $dir.'/'.$uuid.'.csv';
        if (strtolower($file->getClientOriginalExtension()) === 'xlsx') {
            try {
                app(XlsxToCsv::class)->convert($file->getRealPath(), $disk->path($path));
            } catch (\RuntimeException $e) {
                $disk->delete($path);

                throw RuleViolation::because($e->getMessage());
            }
        } else {
            $disk->putFileAs($dir, $file, $uuid.'.csv');
        }

        if ($reader->headers($disk->path($path)) === [] || $reader->countRows($disk->path($path)) === 0) {
            $disk->delete($path);

            throw RuleViolation::because(__('The file is empty, or has a header but no rows.'));
        }

        return redirect()->route('leads.audit.show', $uuid);
    }

    public function show(Request $request, string $audit, LeadImportReader $reader, ReplyAudit $service): View
    {
        abort_unless(preg_match('/^[0-9a-f\-]{36}$/', $audit) === 1, 404);
        $path = 'reply-audits/'.$this->workspace->id().'/'.$audit.'.csv';
        abort_unless(Storage::disk('local')->exists($path), 404);
        $full = Storage::disk('local')->path($path);

        $headers = $reader->headers($full);
        $guess = $service->guessColumns($headers);
        $pick = fn (string $key) => in_array($request->query($key), $headers, true) ? $request->query($key) : ($request->has('received') ? null : $guess[$key]);
        $cols = ['received' => $pick('received'), 'replied' => $pick('replied'), 'name' => $pick('name'), 'value' => $pick('value')];
        $dayFirst = $request->query('order', 'day') !== 'month';

        $result = $cols['received'] ? $service->run($full, $cols, $dayFirst) : null;

        return view('leads.audit.show', [
            'audit' => $audit, 'headers' => $headers, 'cols' => $cols, 'dayFirst' => $dayFirst, 'result' => $result,
            'preview' => collect($reader->rows($full))->take(3),
        ]);
    }
}
