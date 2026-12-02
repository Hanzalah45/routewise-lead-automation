<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Http\Api\PresentCrm;
use App\Http\Controllers\TrashController as TrashScreen;
use App\Models\TrashItem;
use App\Services\Crm\Trash;
use App\Support\RecordVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The 30-day trash. A person sees, restores and removes what they could have deleted themselves, as on screen. */
class TrashController extends CrmApiController
{
    public function index(Request $request, RecordVisibility $visibility, TrashScreen $screen): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'per_page' => ['nullable', 'integer', 'in:25,50,100']]);

        // The screen's own query decides whose deleted records a person sees.
        return $this->paged($screen->index($request, $visibility)->getData()['items'], [PresentCrm::class, 'trashItem']);
    }

    public function restore(Request $request, TrashItem $trashItem, Trash $trash, RecordVisibility $visibility): JsonResponse
    {
        abort_unless($visibility->canDelete($trashItem, $request->user()), 403);

        return $this->done('"'.$trash->restore($trashItem, $request->user()).'" is back.');
    }

    public function destroy(Request $request, TrashItem $trashItem, Trash $trash, RecordVisibility $visibility): JsonResponse
    {
        abort_unless($visibility->canDelete($trashItem, $request->user()), 403);
        $trash->purge($trashItem, $request->user());

        return $this->done('Removed for good.');
    }
}
