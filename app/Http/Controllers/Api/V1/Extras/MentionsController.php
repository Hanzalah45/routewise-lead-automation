<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Api\PresentExtras;
use App\Http\Controllers\MentionController;
use App\Models\Mention;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What teammates asked you to look at. Everyone sees only their own. */
class MentionsController extends ExtrasController
{
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, Mention::for($request->user())->with('lead')->orderByDesc('id'), [PresentExtras::class, 'mention']);
    }

    public function readAll(Request $request, MentionController $screen): JsonResponse
    {
        return $this->done($this->screen(fn () => $screen->readAll($request)));
    }
}
