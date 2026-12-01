<?php

namespace App\Http\Controllers;

use App\Actions\Sources\CreateSource;
use App\Models\LeadSource;
use App\Services\Webhooks\SignatureVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SourceController extends Controller
{
    public function index(): View
    {
        return view('sources.index', [
            'sources' => LeadSource::where('kind', 'webhook')->withCount('leads')->orderBy('name')->get(),
            'health' => app(\App\Services\Leads\SourceHealth::class)->all()->keyBy(fn ($h) => $h['source']->id),
            'base' => url('/api/v1/webhooks'),
            'tolerance' => config('routewise.webhook_tolerance_seconds'),
        ]);
    }

    public function store(Request $request, CreateSource $create): RedirectResponse
    {
        $data = $request->validate(
            ['name' => ['required', 'string', 'min:2', 'max:80', \Illuminate\Validation\Rule::unique('lead_sources', 'name')->where('workspace_id', app(\App\Support\CurrentWorkspace::class)->id())]],
            ['name.unique' => __('You already have a source with this name. Choose a different one.')]
        );

        [$source, $secret] = $create->handle($data['name'], $request->user());

        return redirect()->route('sources.index')->with('status', __('Source ":name" created.', ['name' => $source->name]))->with('revealed', [$source->id => $secret]);
    }

    public function rotate(LeadSource $source): RedirectResponse
    {
        abort_if(! $source->isWebhook(), 404);   // the Manual source has no endpoint to manage
        $secret = LeadSource::generateSecret();
        $source->setSecret($secret);
        $source->save();

        return redirect()->route('sources.index')->with('status', __('New secret generated for :name. The old one stopped working immediately.', ['name' => $source->name]))->with('revealed', [$source->id => $secret]);
    }

    public function toggle(LeadSource $source): RedirectResponse
    {
        abort_if(! $source->isWebhook(), 404);   // the Manual source has no endpoint to manage
        $source->update(['active' => ! $source->active]);

        return redirect()->route('sources.index')->with('status', $source->active ? __(':name is accepting leads.', ['name' => $source->name]) : __(':name is paused. New leads sent to it are refused until you resume it.', ['name' => $source->name]));
    }

    /** A source nobody has used can be removed (a typo, a trial run). One that has leads is paused instead, so no lead loses its origin. */
    public function destroy(Request $request, LeadSource $source): RedirectResponse
    {
        abort_if(! $source->isWebhook(), 404);
        $leads = $source->leads()->count();
        if ($leads > 0) {
            return redirect()->route('sources.index')->with('error', trans_choice('{1} :name has :count lead, so it cannot be deleted. Pause it instead.|[0,*] :name has :count leads, so it cannot be deleted. Pause it instead.', $leads, ['count' => $leads, 'name' => $source->name]));
        }
        $name = $source->name;
        $source->delete();
        \App\Models\AuditLog::record('source.deleted', $request->user(), null, ['name' => $name]);

        return redirect()->route('sources.index')->with('status', __('Source ":name" deleted.', ['name' => $name]));
    }

    /** Sends a real, correctly signed request through the public endpoint so the whole path is exercised. */
    public function test(Request $request, LeadSource $source, SignatureVerifier $signatures): RedirectResponse
    {
        abort_if(! $source->isWebhook(), 404);   // the Manual source has no endpoint to manage
        $stamp = Str::lower(Str::random(5));
        $payload = [
            'name' => 'Test Lead', 'email' => "test.lead+{$stamp}@routewise-demo.example", 'phone' => '+1 415 555 0100',
            'company' => 'HizFlow Test Co', 'job_title' => 'Director of Sales', 'country' => 'US',
            'message' => 'Test lead sent from the HizFlow dashboard. Please ignore. We would like pricing and a demo.', 'consent' => true,
            'external_id' => "dashboard-test-{$stamp}",
        ];
        $body = json_encode($payload);

        $original = app('request');
        $response = app(\Illuminate\Contracts\Http\Kernel::class)->handle(\Illuminate\Http\Request::create(
            url("/api/v1/webhooks/{$source->slug}"), 'POST', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_ROUTEWISE_SIGNATURE' => $signatures->sign($source->secret(), $body),
            ], $body,
        ));
        app()->instance('request', $original);

        $json = json_decode($response->getContent(), true) ?? [];
        if ($response->getStatusCode() === 201 && isset($json['id'])) {
            $lead = \App\Models\Lead::where('uuid', $json['id'])->first();

            return redirect()->route('leads.show', $lead)->with('status', __('Test lead received. It scored :score, so it is rated :tier. It is on your Leads list and counts like any other lead, so mark it as spam if you do not want it.', ['score' => $json['score'], 'tier' => $lead->tier ?? 'new']));
        }

        return redirect()->route('sources.index')->with('error', __('The test lead was not accepted (:reason). Nothing was saved.', ['reason' => $json['error'] ?? __('unknown reason')]));
    }
}
