<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Api\PresentExtras;
use App\Http\Controllers\InboxFocusController;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Validation\Rule;

/** Conversations, one per lead, newest first. The screen decides who is waiting, so its list is the one shown here. */
class InboxController extends ExtrasController
{
    public function __invoke(Request $request, InboxFocusController $screen): JsonResponse
    {
        $request->validate(['tab' => ['nullable', Rule::in(['reply', 'all'])], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $request->query->remove('lead');

        try {
            return $this->paged($screen($request)->getData()['list'], [PresentExtras::class, 'thread']);
        } catch (HttpResponseException) {
            // The screen sends a person back to the last page; here a page past the end is simply empty.
            $asked = (int) $request->query('page');
            $request->query->set('page', 1);
            $first = $screen($request)->getData()['list'];

            return response()->json(['data' => [], 'meta' => ['page' => $asked, 'per_page' => $first->perPage(), 'total' => $first->total(), 'last_page' => $first->lastPage()]]);
        }
    }
}
