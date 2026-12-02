<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Actions\Sources\CreateSource;
use App\Http\Api\PresentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\LeadSource;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lead sources. A signing secret is in the answer only when it is made (create, rotate), as on the web screen. */
class SourcesController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, LeadSource::where('kind', 'webhook')->orderBy('name')->orderBy('id'), [PresentSettings::class, 'source']);
    }

    public function store(Request $request, CreateSource $create, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate(
            ['name' => ['required', 'string', 'min:2', 'max:80', Rule::unique('lead_sources', 'name')->where('workspace_id', $current->id())]],
            ['name.unique' => __('You already have a source with this name. Choose a different one.')]
        );
        [$source, $secret] = $create->handle($data['name'], $request->user());

        return $this->created(PresentSettings::source($source->refresh()) + ['secret' => $secret]);
    }

    public function pause(LeadSource $source): JsonResponse
    {
        return $this->setActive($source, false);
    }

    public function resume(LeadSource $source): JsonResponse
    {
        return $this->setActive($source, true);
    }

    public function rotate(LeadSource $source): JsonResponse
    {
        abort_if(! $source->isWebhook(), 404);   // the Manual source has no endpoint to manage
        $secret = LeadSource::generateSecret();
        $source->setSecret($secret);
        $source->save();

        return $this->one(PresentSettings::source($source) + ['secret' => $secret]);
    }

    private function setActive(LeadSource $source, bool $active): JsonResponse
    {
        abort_if(! $source->isWebhook(), 404);
        $source->update(['active' => $active]);

        return $this->one(PresentSettings::source($source));
    }
}
