<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Api\PresentExtras;
use App\Models\Lead;
use App\Models\LeadAttachment;
use Illuminate\Http\JsonResponse;

/** The names of the files on a lead. The files themselves are not sent or received here. */
class AttachmentsController extends ExtrasController
{
    public function __invoke(Lead $lead): JsonResponse
    {
        return $this->many(LeadAttachment::where('lead_id', $lead->id)->orderByDesc('id')->get()->map([PresentExtras::class, 'attachment']));
    }
}
