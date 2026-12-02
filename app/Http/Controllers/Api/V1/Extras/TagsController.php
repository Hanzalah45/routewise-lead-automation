<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Api\PresentExtras;
use App\Http\Controllers\Api\V1\LeadsController;
use App\Http\Controllers\LeadTagController;
use App\Http\Controllers\TagController;
use App\Models\Lead;
use App\Models\Tag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The workspace's tags, and putting them on leads, by the same rules as the screens. */
class TagsController extends ExtrasController
{
    private const COUNTS = ['leads', 'contacts', 'companies', 'deals'];

    public function index(Request $request): JsonResponse
    {
        return $this->page($request, Tag::withCount(self::COUNTS)->orderBy('name'), [PresentExtras::class, 'tag']);
    }

    public function update(Request $request, Tag $tag, TagController $screen): JsonResponse
    {
        $this->screen(fn () => $screen->update($request, $tag));

        return $this->one(PresentExtras::tag($tag->loadCount(self::COUNTS)));
    }

    public function destroy(Request $request, Tag $tag, TagController $screen): JsonResponse
    {
        return $this->done($this->screen(fn () => $screen->destroy($request, $tag)));
    }

    public function attach(Request $request, Lead $lead, LeadTagController $screen, LeadsController $leads): JsonResponse
    {
        $request->validate(['name' => ['required', 'string']]);
        $this->screen(fn () => $screen->store($request, $lead));

        return $leads->show($lead->refresh());
    }

    public function detach(Request $request, Lead $lead, Tag $tag, LeadTagController $screen, LeadsController $leads): JsonResponse
    {
        $this->screen(fn () => $screen->destroy($request, $lead, $tag));

        return $leads->show($lead->refresh());
    }
}
