<?php

namespace App\Http\Controllers;

use App\Support\Say;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadAttachment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files on a lead: add, download, remove. Files are stored on the private disk under a random name, only documents and pictures are accepted (checked by
 * content, not just by name), and a download always comes as a file to save, never to open in the browser, so an uploaded file cannot run as a page.
 */
class LeadAttachmentController extends Controller
{
    public function store(Request $request, Lead $lead): RedirectResponse
    {
        if ($lead->erased_at !== null) {
            return back()->with('error', __('Personal data was erased for this person, so no files can be added.'));
        }
        $request->validate(
            ['file' => ['required', 'file', 'max:'.LeadAttachment::MAX_KB, 'mimes:'.implode(',', LeadAttachment::EXTENSIONS)]],
            ['file.required' => __('Choose a file to add.'), 'file.max' => __('A file can be at most 10 MB.'), 'file.mimes' => __('Only PDF, pictures (JPG, PNG, GIF, WebP), Word, Excel, CSV and text files can be added.'), 'file.file' => __('Choose a file to add.')],
        );
        $file = $request->file('file');

        if (LeadAttachment::where('lead_id', $lead->id)->count() >= LeadAttachment::MAX_PER_LEAD) {
            return back()->with('error', __('A lead can hold at most :max_per_lead files. Remove one first.', ['max_per_lead' => LeadAttachment::MAX_PER_LEAD]));
        }
        if ((int) LeadAttachment::sum('size') + $file->getSize() > LeadAttachment::MAX_BYTES_PER_WORKSPACE) {
            return back()->with('error', __('Your workspace has used its 500 MB of file space. Remove some files first.'));
        }

        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        if (! in_array($ext, LeadAttachment::EXTENSIONS, true)) {
            return back()->with('error', __('Only PDF, pictures (JPG, PNG, GIF, WebP), Word, Excel, CSV and text files can be added.'));
        }
        $name = $this->cleanName($file->getClientOriginalName(), $ext);
        $uuid = (string) Str::uuid();
        $path = Storage::disk('local')->putFileAs("attachments/{$lead->workspace_id}/{$lead->id}", $file, "{$uuid}.{$ext}");
        if (! $path) {
            return back()->with('error', __('The file could not be saved. Nothing was added.'));
        }

        LeadAttachment::create(['lead_id' => $lead->id, 'uuid' => $uuid, 'name' => $name, 'path' => $path, 'mime' => mb_substr((string) ($file->getMimeType() ?: 'application/octet-stream'), 0, 100),
            'size' => (int) $file->getSize(), 'uploaded_by' => mb_substr($request->user()->name, 0, 100)]);
        $lead->record('attachment_added', Say::t(':user added the file ":file".', ['user' => $request->user()->name, 'file' => (string) $name]));

        return back()->with('status', __('File ":name" added.', ['name' => $name]));
    }

    public function download(Request $request, Lead $lead, LeadAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->lead_id === $lead->id && Storage::disk('local')->exists($attachment->path), 404);
        AuditLog::record('lead.file_downloaded', $request->user(), $lead, ['file' => $attachment->name]);

        return Storage::disk('local')->download($attachment->path, $attachment->name, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(Request $request, Lead $lead, LeadAttachment $attachment): RedirectResponse
    {
        abort_unless($attachment->lead_id === $lead->id, 404);
        $name = $attachment->name;
        $attachment->destroyWithFile();
        $lead->record('attachment_removed', Say::t(':user removed the file ":file".', ['user' => $request->user()->name, 'file' => (string) $name]));

        return back()->with('status', __('File ":name" removed.', ['name' => $name]));
    }

    /** What the person called it, made safe to show and to save: no folders, no control characters, a sensible length, always the real extension. */
    private function cleanName(string $original, string $ext): string
    {
        $base = pathinfo(str_replace('\\', '/', $original), PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', ' ', $base));
        $base = trim((string) preg_replace('/\s+/u', ' ', $base), " .");
        $base = mb_substr($base !== '' ? $base : 'file', 0, 120);

        return "{$base}.{$ext}";
    }
}
