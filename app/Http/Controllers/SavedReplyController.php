<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\SavedReply;
use App\Services\Leads\SavedReplyFiller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Saved replies: shared wording for email and WhatsApp. Anyone who can work leads may add, change or remove them. Choosing one only fills the form. */
class SavedReplyController extends Controller
{
    public function index(): View
    {
        return view('saved-replies.index', [
            'replies' => SavedReply::orderBy('title')->get(),
            'full' => SavedReply::count() >= SavedReply::MAX_PER_WORKSPACE,
        ]);
    }

    public function edit(SavedReply $savedReply): View
    {
        return view('saved-replies.edit', ['reply' => $savedReply]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (SavedReply::count() >= SavedReply::MAX_PER_WORKSPACE) {
            return back()->with('error', __('A workspace can have at most :max_per_workspace saved replies. Delete one you no longer use.', ['max_per_workspace' => SavedReply::MAX_PER_WORKSPACE]));
        }
        $reply = SavedReply::create($this->validated($request) + ['created_by' => $request->user()->name]);
        AuditLog::record('saved_reply.created', $request->user(), $reply, ['title' => $reply->title]);

        return redirect()->route('saved-replies.index')->with('status', __('Saved reply ":title" added.', ['title' => $reply->title]));
    }

    public function update(Request $request, SavedReply $savedReply): RedirectResponse
    {
        $savedReply->update($this->validated($request, $savedReply));
        AuditLog::record('saved_reply.updated', $request->user(), $savedReply, ['title' => $savedReply->title]);

        return redirect()->route('saved-replies.index')->with('status', __('Saved reply ":title" saved.', ['title' => $savedReply->title]));
    }

    public function destroy(Request $request, SavedReply $savedReply): RedirectResponse
    {
        AuditLog::record('saved_reply.deleted', $request->user(), $savedReply, ['title' => $savedReply->title]);
        $savedReply->delete();

        return redirect()->route('saved-replies.index')->with('status', __('Saved reply deleted.'));
    }

    /** Puts a saved reply, with the names filled in, into the email or WhatsApp form of one lead. Nothing is sent and nothing is recorded as contact. */
    public function use(Request $request, Lead $lead, SavedReplyFiller $filler): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['email', 'whatsapp'])],
            'saved_reply_id' => ['required', 'integer'],
        ], ['saved_reply_id.required' => __('Choose a saved reply first.'), 'saved_reply_id.integer' => __('Choose a saved reply first.')]);

        $reply = SavedReply::forChannel($data['channel'])->find($data['saved_reply_id']);
        if (! $reply) {
            return back()->with('error', ($data['channel'] === 'email' ? __('That saved reply is not available for email. It may have been deleted.') : __('That saved reply is not available for WhatsApp. It may have been deleted.')));
        }
        $filled = $filler->fill($reply, $lead, $request->user());
        $limit = $data['channel'] === 'email' ? 5000 : SavedReply::BODY_MAX;
        if (mb_strlen($filled['body']) > $limit) {
            return back()->with('error', __('With the names filled in, this reply is longer than the :limit characters allowed. Shorten the saved reply.', ['limit' => $limit]));
        }

        return back()->with('draft', [
            'channel' => $data['channel'],
            'subject' => $data['channel'] === 'email' ? ($filled['subject'] ?? '') : null,
            'body' => $filled['body'],
            'label' => 'saved reply "'.$reply->title.'"',
            'is_ai' => false,
            'note' => null,
        ]);
    }

    /** @return array<string,mixed> */
    private function validated(Request $request, ?SavedReply $except = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:60'],
            'channel' => ['required', Rule::in(array_keys(SavedReply::CHANNELS))],
            'subject' => ['nullable', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:'.SavedReply::BODY_MAX],
        ], ['channel.in' => __('Choose where this reply can be used.')], ['title' => 'name', 'body' => 'text']);

        $data['title'] = trim($data['title']);
        $data['body'] = trim($data['body']);
        $data['subject'] = ($data['channel'] === 'whatsapp' || blank($data['subject'] ?? null)) ? null : trim($data['subject']);

        if (SavedReply::whereRaw('lower(title) = ?', [mb_strtolower($data['title'])])->when($except, fn ($q) => $q->where('id', '!=', $except->id))->exists()) {
            throw ValidationException::withMessages(['title' => 'You already have a saved reply with this name.']);
        }
        if ($unknown = SavedReplyFiller::unknownFields($data['body'], (string) $data['subject'])) {
            throw ValidationException::withMessages(['body' => 'These names in curly brackets are not known: '.implode(', ', $unknown).'. You can use '.implode(', ', array_map(fn ($k) => '{'.$k.'}', array_keys(SavedReply::FIELDS))).'.']);
        }

        return $data;
    }
}
