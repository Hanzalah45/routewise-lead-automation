<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Answers of the REST API: {"data": ...} for one thing, {"data": [...], "meta": {...}} for a page of a list.
 * Records are shaped by App\Http\Api\Present, so a database column is never exposed by accident.
 */
abstract class ApiController extends Controller
{
    protected function one(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status);
    }

    protected function created(array $data): JsonResponse
    {
        return $this->one($data, 201);
    }

    protected function many(iterable $items): JsonResponse
    {
        return response()->json(['data' => is_array($items) ? array_values($items) : collect($items)->values()->all()]);
    }

    /** One page of a query: ?page= and ?per_page= (1 to 100, 25 when not given). */
    protected function page(Request $request, Builder|Relation $query, callable $map): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return $this->paged($query->paginate((int) $request->query('per_page', 25)), $map);
    }

    protected function paged(LengthAwarePaginator $page, callable $map): JsonResponse
    {
        return response()->json([
            'data' => collect($page->items())->map($map)->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    protected function done(string $message): JsonResponse
    {
        return response()->json(['data' => ['ok' => true, 'message' => $message]]);
    }
}
