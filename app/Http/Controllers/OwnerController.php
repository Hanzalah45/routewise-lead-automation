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
        $start = app(\App\Support\WorkspaceTime::class)->startOfToday();
        $rows = Lead::visible()->whereIn('owner_id', $ids)->where('routed_at', '>=', now()->subDays(7))->toBase()->groupBy('owner_id')
            ->selectRaw('owner_id, COUNT(*) as week, '.\App\Support\SqlDialect::countIf("routed_at >= '".$start->toDateTimeString()."'").' as today, '.\App\Support\SqlDialect::countIf("tier = 'hot'").' as hot')->get()->keyBy('owner_id');
        $today = $rows->map->today;
        $week = $rows->map->week;
        $hot = $rows->map->hot;

        // Paused or away owners that still hold leads are warned about on every page, not only the page they happen to sit on.
        $pausedIds = Owner::where(fn ($q) => $q->where('active', false)->orWhere('away_until', '>', now()))->pluck('id');
        $held = $pausedIds->isEmpty() ? collect() : Lead::whereIn('owner_id', $pausedIds)->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE])->selectRaw('owner_id, count(*) c')->groupBy('owner_id')->pluck('c', 'owner_id');

        return view('owners.index', [
            'owners' => $owners, 'today' => $today, 'week' => $week, 'hot' => $hot, 'held' => $held,
            'paused' => $held->isEmpty() ? collect() : Owner::whereIn('id', $held->keys())->orderBy('name')->get(),
            'assignable' => Owner::where('active', true)->orderBy('name')->get(['id', 'name']),
            'catchAll' => app(\App\Services\Leads\LeadRouter::class)->configuredCatchAll()?->id,
            'catchAllNote' => (function () {
                $router = app(\App\Services\Leads\LeadRouter::class);
                $backup = $router->configuredCatchAll();

                return $backup && ! $router->catchAll() ? "{$backup->name} is ".($backup->active ? 'away' : 'paused').' right now, so this backup is not working. Choose someone else.' : null;
            })(),
        ]);
    }

    /** Who takes a lead nobody else can. Empty means such a lead stays unassigned (and the manager address is told). Admins only. */
    public function catchAll(Request $request): RedirectResponse
    {
        $id = $request->input('owner_id');
        if (is_array($id)) {   // a list where one choice was expected is a refused form, not a crash
            return back()->withErrors(['owner_id' => 'Choose an owner who is active, or leave it empty.']);
        }
        $owner = filled($id) ? (ctype_digit((string) $id) ? Owner::where('active', true)->find((int) $id) : null) : null;
        if (filled($id) && ! $owner) {
            return back()->withErrors(['owner_id' => 'Choose an owner who is active, or leave it empty.']);
        }
        \App\Models\Setting::put('routing.fallback_owner_id', $owner ? (string) $owner->id : null);
        \App\Models\AuditLog::record('owners.catch_all', $request->user(), $owner, ['owner' => $owner?->name]);

        return redirect()->route('owners.index')->with('status', $owner ? __(':name now takes leads nobody else can.', ['name' => $owner->name]) : __('Leads nobody can take now stay unassigned. The manager address is told.'));
    }

    /** Moves everything a paused owner holds to another active owner, or to nobody. Managers and above. */
    public function handover(Request $request, Owner $owner, \App\Actions\Leads\HandOverOwner $handover): RedirectResponse
    {
        $to = $request->input('to') === 'none' ? null : Owner::where('active', true)->find((int) $request->input('to'));
        if ($request->input('to') !== 'none' && ! $to) {
            return back()->with('error', __('Choose an active owner, or unassigned.'));
        }
        $moved = $handover->handle($owner, $to, $request->user());

        return back()->with('status', trans_choice('{1} :count lead moved from :from to :to.|[0,*] :count leads moved from :from to :to.', $moved, ['count' => $moved, 'from' => $owner->name, 'to' => $to?->name ?? __('nobody')]));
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

        return redirect()->route('owners.index')->with('status', __(':name added.', ['name' => $owner->name]));
    }

    public function update(Request $request, Owner $owner): RedirectResponse
    {
        $owner->update($this->validated($request, $owner) + ['active' => $request->boolean('active')]);
        app(\App\Support\RecordVisibility::class)->flush();

        return redirect()->route('owners.index')->with('status', __(':name updated.', ['name' => $owner->name]));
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
            'away_until' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'whatsapp_number' => ['nullable', 'string', 'max:30'],
            'whatsapp_allowed' => ['nullable', 'boolean'],
            // The login this owner profile belongs to: an active member of this workspace, and each login links to at most one profile.
            'user_id' => ['nullable', Rule::exists('workspace_user', 'user_id')->where('workspace_id', app(\App\Support\CurrentWorkspace::class)->id())->where('status', 'active'), Rule::unique('owners', 'user_id')->where('workspace_id', app(\App\Support\CurrentWorkspace::class)->id())->ignore($owner?->id)],
        ], ['regions.regex' => __('Use two-letter country codes separated by commas, for example US, CA.'), 'segments.regex' => __('Use enterprise, smb, or both separated by a comma.'), 'user_id.unique' => __('That login is already linked to another owner profile.'), 'user_id.exists' => __('Choose an active member of this workspace.'), 'email.unique' => __('There is already an owner with this email.'), 'capacity_per_day.min' => __('Leads per day must be at least 1.'), 'capacity_per_day.max' => __('Leads per day can be at most 500.')], ['name' => 'owner name', 'capacity_per_day' => 'leads per day', 'crm_owner_id' => 'CRM owner id', 'user_id' => 'linked login']);

        $data['regions'] = $this->clean($data['regions'] ?? null, true);
        foreach (array_filter(explode(',', (string) $data['regions'])) as $code) {
            if (! array_key_exists($code, \App\Support\Countries::all())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['regions' => "{$code} is not a country code we know. Use two-letter codes such as US or PK."]);
            }
        }
        $data['segments'] = $this->clean($data['segments'] ?? null, false);

        // "Away until" is typed in the workspace's time zone and stored in UTC. It must still be ahead, and not absurdly far.
        $data['away_until'] = null;
        if (filled($request->input('away_until'))) {
            $away = app(\App\Support\WorkspaceTime::class)->parse((string) $request->input('away_until'));
            if ($away->lessThanOrEqualTo(now())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['away_until' => 'Pick a time in the future, or clear the field to bring this person back now.']);
            }
            if ($away->greaterThan(now()->addYear())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['away_until' => 'Away can be at most one year. Pause the person instead for longer.']);
            }
            $data['away_until'] = $away;
        }

        $whatsapp = $this->whatsappFields($request, $owner, $data);   // also removes the two form-only keys from $data

        return $data + $whatsapp;
    }

    /**
     * WhatsApp alerts for this person: a number (kept in international form) and, separately, the permission to use it. Permission is
     * recorded with who ticked it and when. A different number needs its own permission, un-ticking withdraws it, and a person who wrote
     * STOP stays switched off until the box is ticked again.
     *
     * @return array<string,mixed>
     */
    private function whatsappFields(Request $request, ?Owner $owner, array &$data): array
    {
        $raw = trim((string) ($data['whatsapp_number'] ?? ''));
        $ticked = $request->boolean('whatsapp_allowed');
        unset($data['whatsapp_number'], $data['whatsapp_allowed']);

        $none = ['whatsapp_e164' => null, 'whatsapp_consent_at' => null, 'whatsapp_consent_by' => null, 'whatsapp_opted_out_at' => null];
        if ($raw === '') {
            return $none;
        }
        $e164 = app(\App\Services\Leads\LeadNormalizer::class)->phoneE164($raw, app(\App\Support\CurrentWorkspace::class)->get()?->country);
        if ($e164 === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['whatsapp_number' => 'Write the number with its country code, for example +971 4 555 0188.']);
        }
        if (Owner::where('whatsapp_e164', $e164)->when($owner, fn ($q) => $q->where('id', '!=', $owner->id))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['whatsapp_number' => 'Another owner already uses this WhatsApp number.']);
        }

        $same = $owner !== null && $owner->whatsapp_e164 === $e164;
        $out = ['whatsapp_e164' => $e164, 'whatsapp_consent_at' => null, 'whatsapp_consent_by' => null, 'whatsapp_opted_out_at' => $same ? $owner->whatsapp_opted_out_at : null];
        if ($ticked) {
            $keep = $same && $owner->whatsapp_consent_at !== null && $owner->whatsapp_opted_out_at === null;
            $out['whatsapp_consent_at'] = $keep ? $owner->whatsapp_consent_at : now();
            $out['whatsapp_consent_by'] = $keep ? $owner->whatsapp_consent_by : $request->user()?->id;
            $out['whatsapp_opted_out_at'] = null;   // ticking again is the way back after STOP
        }

        return $out;
    }

    /** Sends one test alert to this person's WhatsApp so the number can be checked before a real lead needs it. Admins only. */
    public function whatsappTest(Request $request, Owner $owner, \App\Services\Notifications\OutboxDelivery $delivery): RedirectResponse
    {
        if (! $owner->canGetWhatsAppAlerts()) {
            return back()->with('error', __(':name has not allowed WhatsApp alerts yet, or wrote STOP. Tick the box and save first.', ['name' => $owner->name]));
        }
        if (! \App\Services\Messaging\WhatsAppConnection::alertsReady()) {
            return back()->with('error', __('Connect WhatsApp and save the alert template under Integrations first.'));
        }
        $row = \App\Models\OutboxMessage::create(['channel' => 'whatsapp', 'recipient' => $owner->whatsapp_e164, 'subject' => "Test alert for {$owner->name}", 'body' => 'This is a test alert. If you can read it, alerts to this number work']);
        $status = $delivery->deliverNow($row);
        \App\Models\AuditLog::record('owner.whatsapp_test', $request->user(), $owner, ['status' => $status]);

        return $status === 'sent'
            ? back()->with('status', __('Test alert sent to :name\'s WhatsApp. Ask them to check.', ['name' => $owner->name]))
            : back()->with('error', __('The test alert was not sent: :error', ['error' => $row->refresh()->error ?: __('WhatsApp did not accept it.')]));
    }

    private function clean(?string $value, bool $upper): ?string
    {
        $items = array_filter(array_map('trim', explode(',', (string) $value)));

        return $items === [] ? null : implode(',', array_map(fn ($i) => $upper ? strtoupper($i) : strtolower($i), $items));
    }
}
