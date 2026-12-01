<?php

namespace App\Http\Controllers;

use App\Models\AlertPreference;
use App\Services\Notifications\AlertPreferenceCheck;
use App\Support\WorkspaceTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** A person's own alert settings in this workspace: quiet hours and three switches. Everyone edits only their own. */
class MyAlertsController extends Controller
{
    private const TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public function edit(Request $request, AlertPreferenceCheck $check): View
    {
        $prefs = AlertPreference::forUser($request->user());

        return view('my-alerts.edit', [
            'prefs' => $prefs, 'zone' => app(WorkspaceTime::class)->zone(), 'now' => $check->nowLocal(),
            'quietNow' => $prefs->isQuietAt($check->nowLocal()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'quiet_from' => ['nullable', 'string', 'regex:'.self::TIME],
            'quiet_to' => ['nullable', 'string', 'regex:'.self::TIME],
        ], ['quiet_from.regex' => __('Enter the time as hours and minutes, for example 22:00.'), 'quiet_to.regex' => __('Enter the time as hours and minutes, for example 07:00.')], ['quiet_from' => 'quiet from', 'quiet_to' => 'quiet until']);

        $from = $data['quiet_from'] ?? null;
        $to = $data['quiet_to'] ?? null;
        if (filled($from) xor filled($to)) {
            throw ValidationException::withMessages([filled($from) ? 'quiet_to' : 'quiet_from' => 'Set both times, or leave both empty for no quiet hours.']);
        }
        if (filled($from) && $from === $to) {
            throw ValidationException::withMessages(['quiet_to' => 'The two times are the same, so the quiet hours would be empty. Choose different times, or clear both.']);
        }

        AlertPreference::updateOrCreate(['user_id' => $request->user()->id], [
            'quiet_from' => filled($from) ? $from : null, 'quiet_to' => filled($to) ? $to : null,
            'email_arrived' => $request->boolean('email_arrived'), 'email_mentions' => $request->boolean('email_mentions'), 'email_nudges' => $request->boolean('email_nudges'),
        ]);

        return redirect()->route('my-alerts.edit')->with('status', __('Your alert settings are saved.'));
    }
}
