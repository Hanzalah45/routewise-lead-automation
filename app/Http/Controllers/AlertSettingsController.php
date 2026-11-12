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
        $names = $members->pluck('name', 'id')->all();
        $reassign = $settings->reassignOnMiss();
        $plans = [];
        $summaries = [];
        foreach (AlertPlan::EVENTS as $event) {
            $plans[$event] = $alerts->get($event);
            $summaries[$event] = $alerts->summary($event, $plans[$event], $names, $reassign);
        }

        return view('alerts.edit', [
            'events' => AlertPlan::TITLES, 'plans' => $plans, 'summaries' => $summaries, 'members' => $members,
            'reassign' => $reassign, 'manager' => $settings->managerEmail(),
            'slackOn' => SlackConnection::isConnected(), 'emailOn' => SendLeadEmail::delivers(),
        ]);
    }

    public function update(Request $request, AlertPlan $alerts, EngageSettings $settings): RedirectResponse
    {
        $ids = $this->members()->pluck('id')->all();
        $rules = ['reassign' => ['nullable', 'boolean']];
        $messages = [];
        foreach (AlertPlan::EVENTS as $event) {
            $title = strtolower(AlertPlan::TITLES[$event]);
            $rules["{$event}.slack"] = ['required', Rule::in(AlertPlan::slackChoices($event))];
            $rules["{$event}.users"] = ['nullable', 'array', 'max:25'];
            $rules["{$event}.users.*"] = ['integer', Rule::in($ids)];
            $messages["{$event}.slack.in"] = "Choose what Slack should do when {$title}.";
            $messages["{$event}.users.*.in"] = 'Pick only people who are active members of this workspace.';
        }
        $request->validate($rules, $messages);

        foreach (AlertPlan::EVENTS as $event) {
            $alerts->save($event, [
                'assignee' => $request->boolean("{$event}.assignee"), 'previous' => $request->boolean("{$event}.previous"),
                'manager' => $request->boolean("{$event}.manager"), 'users' => (array) $request->input("{$event}.users", []),
                'slack' => (string) $request->input("{$event}.slack"),
            ]);
        }
        $settings->save(['sla.reassign_on_miss' => $request->boolean('reassign') ? 1 : 0]);

        return redirect()->route('alerts.edit')->with('status', 'Alert settings saved. New leads use them straight away.');
    }

    /** The active logins of this workspace, for the "also tell these people" lists. */
    private function members(): \Illuminate\Support\Collection
    {
        return app(CurrentWorkspace::class)->require()->memberships()->where('status', 'active')->with('user')->get()
            ->map(fn ($m) => $m->user ? (object) ['id' => $m->user->id, 'name' => $m->user->name, 'email' => $m->user->email, 'role' => $m->role] : null)
            ->filter()->sortBy('name')->values();
    }
}
