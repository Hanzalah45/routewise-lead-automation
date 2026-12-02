<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Api\PresentExtras;
use App\Http\Controllers\SearchController as SearchScreen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The one search box: the screen's own search, so "who may see this" is decided in one place. */
class SearchController extends ExtrasController
{
    public function __invoke(Request $request, SearchScreen $screen): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $data = $screen($request)->getData();

        return $this->one(PresentExtras::search($data['q'], $data['results'] ?? []));
    }
}
