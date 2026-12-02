<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Exceptions\RuleViolation;
use App\Http\Api\PresentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\SavedReplyController;
use App\Models\AuditLog;
use App\Models\SavedReply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Saved replies, checked by the same rules as the web form (SavedReplyController). */
class SavedRepliesController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, SavedReply::orderBy('title')->orderBy('id'), [PresentSettings::class, 'savedReply']);
    }

    public function store(Request $request): JsonResponse
    {
        if (SavedReply::count() >= SavedReply::MAX_PER_WORKSPACE) {
            throw RuleViolation::because(__('A workspace can have at most :max_per_workspace saved replies. Delete one you no longer use.', ['max_per_workspace' => SavedReply::MAX_PER_WORKSPACE]));
        }
        $reply = SavedReply::create($this->validated($request) + ['created_by' => $request->user()->name]);
        AuditLog::record('saved_reply.created', $request->user(), $reply, ['title' => $reply->title]);

        return $this->created(PresentSettings::savedReply($reply));
    }

    /** Only the fields sent change. */
    public function update(Request $request, SavedReply $savedReply): JsonResponse
    {
        $request->merge(array_diff_key($savedReply->only(['title', 'channel', 'subject', 'body']), $request->all()));
        $savedReply->update($this->validated($request, $savedReply));
        AuditLog::record('saved_reply.updated', $request->user(), $savedReply, ['title' => $savedReply->title]);

        return $this->one(PresentSettings::savedReply($savedReply));
    }

    public function destroy(Request $request, SavedReply $savedReply): JsonResponse
    {
        AuditLog::record('saved_reply.deleted', $request->user(), $savedReply, ['title' => $savedReply->title]);
        $savedReply->delete();

        return $this->done(__('Saved reply deleted.'));
    }

    /** The web controller's own (private) checks, so the two can never disagree. */
    private function validated(Request $request, ?SavedReply $except = null): array
    {
        return (fn () => $this->validated($request, $except))->call(app(SavedReplyController::class));
    }
}
