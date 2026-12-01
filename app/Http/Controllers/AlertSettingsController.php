<?php

namespace App\Http\Controllers;

use App\Actions\Leads\SendLeadEmail;
use App\Services\Engage\AlertPlan;
use App\Services\Engage\EngageSettings;
use App\Services\Notifications\SlackConnection;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Who is told, and where, when a lead arrives and when nobody answers it. Everyone can read it; only admins can change it. */
class AlertSettingsController extends Controller
{
    public function edit(AlertPlan $alerts, EngageSettings $settings): View
    {
        $members = $this->members();
        $handlers = $this->handlers($members);
        $names = $members->pluck('name', 'id')->all();
        $ownerNames = $handlers->pluck('name', 'id')->all();
        $reassign = $settings->reassignOnMiss();
        $plans = [];
        $summaries = [];
        foreach (AlertPlan::EVENTS as $event) {
            $plans[$event] = $alerts->get($event);
            $summaries[$event] = $alerts->summary($event, $plans[$event], $names, $reassign, $ownerNames);
        }

        return view('alerts.edit', [
            'events' => AlertPlan::TITLES, 'plans' => $plans, 'summaries' => $summaries, 'members' => $members, 'handlers' => $handlers,
            'reassign' => $reassign, 'manager' => $settings->managerEmail(),
            'slackOn' => SlackConnection::isConnected(), 'emailOn' => SendLeadEmail::delivers(),
            'waReady' => \App\Services\Messaging\WhatsAppConnection::alertsReady(),
            'waPlan' => \App\Services\Messaging\WhatsAppConnection::planAllows(),
            'problems' => $this->problems($plans, $members, \App\Models\Owner::where('active', true)->pluck('id')->all(), $settings->managerEmail()),
            'recent' => $this->recent(),
        ]);
    }

    /**
     * Things that would make a chosen alert fail quietly, in plain words: a manager address that is empty or not an email, and people
     * who were chosen but have since left the workspace or been paused.
     *
     * @return list<string>
     */
    private function problems(array $plans, \Illuminate\Support\Collection $members, array $activeOwnerIds, string $manager): array
    {
        $out = [];
        $managerOk = (bool) filter_var($manager, FILTER_VALIDATE_EMAIL);
        $memberIds = $members->pluck('id')->all();
        $handlerIds = $activeOwnerIds;
        foreach (AlertPlan::EVENTS as $i => $event) {
            $step = 'Step '.($i + 1);
            $p = $plans[$event];
            if ($p['manager'] && ! $managerOk) {
                $out[] = "{$step} emails the manager address, but it is empty or not a valid email, so that alert cannot be sent. Fix it on the Response time page.";
            }
            $gone = count(array_diff($p['users'], $memberIds)) + count(array_diff($p['owners'], $handlerIds));
            if ($gone > 0) {
                $out[] = "{$step} lists ".($gone === 1 ? 'a person' : "{$gone} people").' who left the workspace or were paused. They will not be told. Saving this page removes them from the list.';
            }
        }

        return $out;
    }

    /** What happened to the alerts of the last 24 hours, by outcome, so a page of settings is never the only evidence. @return array<string,int> */
    private function recent(): array
    {
        $rows = \App\Models\OutboxMessage::where('created_at', '>=', now()->subDay())->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return ['sent' => (int) ($rows['sent'] ?? 0), 'pending' => (int) ($rows['pending'] ?? 0), 'skipped' => (int) ($rows['skipped'] ?? 0), 'failed' => (int) ($rows['failed'] ?? 0)];
    }

    public function update(Request $request, AlertPlan $alerts, EngageSettings $settings): RedirectResponse
    {
        $members = $this->members();
        $ids = $members->pluck('id')->all();
        $ownerIds = $this->handlers($members)->pluck('id')->all();
        $rules = ['reassign' => ['nullable', 'boolean']];
        $messages = [];
        foreach (AlertPlan::EVENTS as $event) {
            $title = strtolower(AlertPlan::TITLES[$event]);
            $rules["{$event}.slack"] = ['required', Rule::in(AlertPlan::slackChoices($event))];
            $rules["{$event}.users"] = ['nullable', 'array', 'max:25'];
            $rules["{$event}.users.*"] = ['integer', Rule::in($ids)];
            $rules["{$event}.owners"] = ['nullable', 'array', 'max:50'];
            $rules["{$event}.owners.*"] = ['integer', Rule::in($ownerIds)];
            $rules["{$event}.whatsapp"] = ['nullable', 'boolean'];
            $messages["{$event}.slack.in"] = "Choose what Slack should do when {$title}.";
            $messages["{$event}.users.*.in"] = 'Pick only people who are active members of this workspace.';
            $messages["{$event}.owners.*.in"] = 'Pick only owners who are active in this workspace.';
        }
        $request->validate($rules, $messages);

        // A missed deadline must never pass in silence, so steps 2 and 3 have to tell somebody (or post to Slack).
        foreach (['missed_first', 'missed_second'] as $event) {
            $anyone = $request->boolean("{$event}.assignee") || $request->boolean("{$event}.previous") || $request->boolean("{$event}.manager")
                || (array) $request->input("{$event}.users", []) !== [] || (array) $request->input("{$event}.owners", []) !== [] || $request->input("{$event}.slack") !== 'off';
            if (! $anyone) {
                throw \Illuminate\Validation\ValidationException::withMessages(["{$event}.assignee" => ($event === 'missed_first' ? 'Step 2' : 'Step 3').' has to tell somebody or post to Slack. Otherwise a lead nobody answered would go unnoticed.']);
            }
        }

        // All three steps and the reassign switch are saved together or not at all.
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $alerts, $settings) {
            foreach (AlertPlan::EVENTS as $event) {
                $alerts->save($event, [
                    'assignee' => $request->boolean("{$event}.assignee"), 'previous' => $request->boolean("{$event}.previous"),
                    'manager' => $request->boolean("{$event}.manager"), 'users' => (array) $request->input("{$event}.users", []), 'owners' => (array) $request->input("{$event}.owners", []),
                    'slack' => (string) $request->input("{$event}.slack"), 'whatsapp' => $request->boolean("{$event}.whatsapp"),
                ]);
            }
            $settings->save(['sla.reassign_on_miss' => ($request->has('reassign') ? $request->boolean('reassign') : $settings->reassignOnMiss()) ? 1 : 0]);
        });

        \App\Models\AuditLog::record('alerts.updated', $request->user(), null, ['reassign' => $settings->reassignOnMiss()]);

        return redirect()->route('alerts.edit')->with('status', __('Alert settings saved. New leads use them straight away.'));
    }

    /**
     * The active owners (the people leads are routed to) who are NOT already listed as a login, so nobody shows twice. Most small teams
     * have owners without a login, so the "also tell these people" list must offer them too.
     *
     * @return \Illuminate\Support\Collection<int,object{id:int,name:string,email:string}>
     */
    private function handlers(\Illuminate\Support\Collection $members): \Illuminate\Support\Collection
    {
        $loginIds = $members->pluck('id')->all();

        return \App\Models\Owner::where('active', true)->orderBy('name')->orderBy('id')->get(['id', 'name', 'email', 'user_id'])
            ->reject(fn ($o) => $o->user_id !== null && in_array((int) $o->user_id, $loginIds, true))
            ->map(fn ($o) => (object) ['id' => $o->id, 'name' => $o->name, 'email' => $o->email])->values();
    }

    /** The active logins of this workspace, for the "also tell these people" lists. */
    private function members(): \Illuminate\Support\Collection
    {
        return app(CurrentWorkspace::class)->require()->memberships()->where('status', 'active')->with('user')->get()
            ->map(fn ($m) => $m->user ? (object) ['id' => $m->user->id, 'name' => $m->user->name, 'email' => $m->user->email, 'role' => $m->role] : null)
            ->filter()->sortBy('name')->values();
    }
}
