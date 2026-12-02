<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Models\Setting;
use App\Services\Leads\ReviewRequests;
use Illuminate\Http\JsonResponse;

/** The review link and message (admins and owners). */
class ReviewsController extends ExtrasController
{
    public function __invoke(): JsonResponse
    {
        return $this->one([
            'link' => ReviewRequests::link(), 'message' => ReviewRequests::message(),
            'is_default_message' => blank(Setting::get('reviews.message')), 'placeholders' => ReviewRequests::FIELDS,
        ]);
    }
}
