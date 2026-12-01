<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * One rule for every list: 25 rows a page (25, 50 or 100 on request), and a page number that no longer exists
 * (someone typed page 9999, or the last rows were removed) leads to the last real page with a short notice, never an empty or broken page.
 */
class Paging
{
    public const SIZES = [25, 50, 100];

    public static function size(?int $default = null): int
    {
        $asked = (int) request()->query('per_page');

        return in_array($asked, self::SIZES, true) ? $asked : ($default ?? self::SIZES[0]);
    }

    /** Sends the person to the last real page when the page they asked for is past the end. */
    public static function guard(LengthAwarePaginator $page): LengthAwarePaginator
    {
        if ($page->total() > 0 && $page->currentPage() > $page->lastPage()) {
            throw new HttpResponseException(redirect($page->url($page->lastPage()))->with('notice', __('That page no longer exists, so this is the last page.')));
        }

        return $page;
    }
}
