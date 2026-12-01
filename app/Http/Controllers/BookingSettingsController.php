<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Meeting;
use App\Services\Booking\BookingSettings;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Settings > Booking page (admins and owners): the opening hours, length and rules of the public page where customers pick a time. */
class BookingSettingsController extends Controller
{
    public function edit(BookingSettings $s): View
    {
        return view('booking.settings', ['s' => $s, 'url' => route('book.page', app(CurrentWorkspace::class)->require()->slug)]);
    }

    public function save(Request $request, BookingSettings $s): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'title' => ['required', 'string', 'max:80'],
            'intro' => ['nullable', 'string', 'max:400'],
            'where' => ['nullable', 'string', 'max:150'],
            'minutes' => ['required', 'integer', Rule::in(Meeting::MINUTES)],
            'notice_hours' => ['required', 'integer', Rule::in(BookingSettings::NOTICE_HOURS)],
            'days_ahead' => ['required', 'integer', Rule::in(BookingSettings::DAYS_AHEAD)],
            'capacity' => ['required', 'integer', 'between:1,'.BookingSettings::MAX_CAPACITY],
            'hours' => ['nullable', 'array'],
            'hours.*' => ['nullable', 'array'],
            'hours.*.on' => ['nullable', 'boolean'],
            'hours.*.open' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'hours.*.close' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ], ['hours.*.open.regex' => __('Use a time like 09:00.'), 'hours.*.close.regex' => __('Use a time like 17:00.')], ['title' => 'name of the visit', 'where' => 'place or link', 'notice_hours' => 'notice', 'days_ahead' => 'how far ahead', 'capacity' => 'visits at the same time']);

        $hours = [];
        foreach (array_keys(BookingSettings::DAYS) as $d) {
            $row = $data['hours'][$d] ?? [];
            if (empty($row['on'])) {
                $hours[$d] = null;
                continue;
            }
            $open = (string) ($row['open'] ?? '');
            $close = (string) ($row['close'] ?? '');
            if (! BookingSettings::validTime($open) || ! BookingSettings::validTime($close) || $open >= $close) {
                throw ValidationException::withMessages(["hours.$d.open" => BookingSettings::DAYS[$d].': the opening time must be earlier than the closing time.']);
            }
            $hours[$d] = [$open, $close];
        }
        $enabled = (bool) ($data['enabled'] ?? false);
        if ($enabled && ! array_filter($hours)) {
            throw ValidationException::withMessages(['hours' => 'Open at least one day, or the page would have no times to offer.']);
        }

        $s->save(['enabled' => $enabled ? 1 : 0, 'title' => trim($data['title']), 'intro' => trim((string) ($data['intro'] ?? '')) ?: null, 'where' => trim((string) ($data['where'] ?? '')) ?: null,
            'minutes' => (int) $data['minutes'], 'notice_hours' => (int) $data['notice_hours'], 'days_ahead' => (int) $data['days_ahead'], 'capacity' => (int) $data['capacity'], 'hours' => json_encode($hours)]);
        AuditLog::record('booking.settings_saved', $request->user(), null, ['enabled' => $enabled]);

        return redirect()->route('booking.settings')->with('status', $enabled ? __('Saved. The booking page is open: anyone with the link can pick a time.') : __('Saved. The booking page is switched off.'));
    }
}
