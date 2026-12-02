<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Http\Controllers\Api\V1\ApiController;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

abstract class CrmApiController extends ApiController
{
    /**
     * One page of a list that the screen's own query class pages itself. Those send a browser past the last page back to it;
     * an API caller gets an empty page instead.
     *
     * @param  Closure(int):LengthAwarePaginator  $run  given the page size
     */
    protected function listed(Request $request, Closure $run): LengthAwarePaginator
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $perPage = (int) $request->query('per_page', 25);
        $asked = (int) $request->query('page', 1);

        try {
            return $run($perPage);
        } catch (HttpResponseException) {
            $request->query->set('page', 1);

            return new \Illuminate\Pagination\LengthAwarePaginator([], $run($perPage)->total(), $perPage, $asked);
        }
    }
}
