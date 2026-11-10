<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Owner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OwnerController extends Controller
{
    public function index(): View
    {
        $owners = \App\Support\Paging::guard(Owner::orderByDesc('active')->orderBy('name')->orderBy('id')->paginate(\App\Support\Paging::size())->withQueryString());
        $ids = $owners->getCollection()->pluck('id');

        // Today, the last 7 days and hot leads for the owners on this page, counted in one pass over the week.
        $start = now()->startOfDay();
        $rows = Lead::visible()->whereIn('owner_id', $ids)->where('routed_at', '>=', now()->subDays(7))->toBase()->groupBy('owner_id')
            ->selectRaw('owner_id, COUNT(*) as week, '.\App\Support\SqlDialect::countIf("routed_at >= '".$start->toDateTimeString()."'").' as today, '.\App\Support\SqlDialect::countIf("tier = 'hot'").' as hot')->get()->keyBy('owner_id');
        $today = $rows->map->today;
        $week = $rows->map->week;
        $hot = $rows->map->hot;

        // Paused owners that still hold leads are warned about on every page, not only the page they happen to sit on.
        $pausedIds = Owner::where('active', false)->pluck('id');
        $held = $pausedIds->isEmpty() ? collect() : Lead::whereIn('owner_id', $pausedIds)->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE])->selectRaw('owner_id, count(*) c')->groupBy('owner_id')->pluck('c', 'owner_id');

        return view('owners.index', [
            'owners' => $owners, 'today' => $today, 'week' => $week, 'hot' => $hot, 'held' => $held,
            'paused' => $held->isEmpty() ? collect() : Owner::whereIn('id', $held->keys())->orderBy('name')->get(),
            'assignable' => Owner::where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Moves everything a paused owner holds to another active owner, or to nobody. Managers and above. */
    public function handover(Request $request, Owner $owner, \App\Actions\Leads\HandOverOwner $handover): RedirectResponse
    {
        $to = $request->input('to') === 'none' ? null : Owner::where('active', true)->find((int) $request->input('to'));
        if ($request->input('to') !== 'none' && ! $to) {
            return back()->with('error', 'Choose an active owner, or unassigned.');
        }
        $moved = $handover->handle($owner, $to, $request->user());

        return back()->with('status', "{$moved} leads moved from {$owner->name} to ".($to?->name ?? 'nobody').'.');
    }

    public function create(): View
    {
        return view('owners.form', ['owner' => new Owner(['capacity_per_day' => 20, 'active' => true]), 'members' => $this->members(), 'linked' => Owner::whereNotNull('user_id')->pluck('name', 'user_id')]);
    }

    public function edit(Owner $owner): View
    {
        return view('owners.form', ['owner' => $owner, 'members' => $this->members(), 'linked' => Owner::whereNotNull('user_id')->pluck('name', 'user_id')]);
    }

    /** The active logins of this workspace an owner profile can be linked to. */
    private function members(): \Illuminate\Support\Collection
    {
        return app(\App\Support\CurrentWorkspace::class)->require()->memberships()->where('status', 'active')->with('user')->get()->pluck('user')->filter()->sortBy('name')->values();
    }

    public function store(Request $request): RedirectResponse
    {
        $owner = Owner::create($this->validated($request) + ['active' => true]);
        app(\App\Support\RecordVisibility::class)->flush();

        return redirect()->route('owners.index')->with('status', "{$owner->name} added.");
    }

    public function update(Request $request, Owner $owner): RedirectResponse
    {
        $owner->update($this->validated($request, $owner) + ['active' => $request->boolean('active')]);
        app(\App\Support\RecordVisibility::class)->flush();

        return redirect()->route('owners.index')->with('status', "{$owner->name} updated.");
    }

    /** @return array<string,mixed> */
    private function validated(Request $request, ?Owner $owner = null): array
    {
        // The form offers the two segments as tick boxes; they are stored as the same comma list the router already reads.
        if ($request->has('segments_form')) {
            $request->merge(['segments' => implode(',', array_values(array_intersect(['enterprise', 'smb'], (array) $request->input('segments_list', []))))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('owners', 'email')->where('workspace_id', app(\App\Support\CurrentWorkspace::class)->id())->ignore($owner?->id)],
            'regions' => ['nullable', 'string', 'max:120', 'regex:/^\s*([A-Za-z]{2}\s*(,\s*[A-Za-z]{2}\s*)*)?$/'],
            'segments' => ['nullable', 'string', 'max:60', 'regex:/^\s*((enterprise|smb)\s*(,\s*(enterprise|smb)\s*)*)?$/i'],
            'capacity_per_day' => ['required', 'integer', 'min:1', 'max:500'],
            'crm_owner_id' => ['nullable', 'string', 'max:60'],
            // The login this owner profile belongs to: an active member of this workspace, and each login links to at most one profile.
            'user_id' => ['nullable', Rule::exists('workspace_user', 'user_id')->where('workspace_id', app(\App\Support\CurrentWorkspace::class)->id())->where('status', 'active'), Rule::unique('owners', 'user_id')->where('workspace_id', app(\App\Support\CurrentWorkspace::class)->id())->ignore($owner?->id)],
        ], ['regions.regex' => 'Use two-letter country codes separated by commas, for example US, CA.', 'segments.regex' => 'Use enterprise, smb, or both separated by a comma.', 'user_id.unique' => 'That login is already linked to another owner profile.', 'user_id.exists' => 'Choose an active member of this workspace.', 'email.unique' => 'There is already an owner with this email.', 'capacity_per_day.min' => 'Leads per day must be at least 1.', 'capacity_per_day.max' => 'Leads per day can be at most 500.'], ['name' => 'owner name', 'capacity_per_day' => 'leads per day', 'crm_owner_id' => 'CRM owner id', 'user_id' => 'linked login']);

        $data['regions'] = $this->clean($data['regions'] ?? null, true);
        foreach (array_filter(explode(',', (string) $data['regions'])) as $code) {
            if (! array_key_exists($code, \App\Support\Countries::all())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['regions' => "{$code} is not a country code we know. Use two-letter codes such as US or PK."]);
            }
        }
        $data['segments'] = $this->clean($data['segments'] ?? null, false);

        return $data;
    }

    private function clean(?string $value, bool $upper): ?string
    {
        $items = array_filter(array_map('trim', explode(',', (string) $value)));

        return $items === [] ? null : implode(',', array_map(fn ($i) => $upper ? strtoupper($i) : strtolower($i), $items));
    }
}
