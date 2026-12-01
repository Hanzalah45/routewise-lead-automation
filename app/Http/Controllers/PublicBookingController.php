<?php

namespace App\Http\Controllers;

use App\Support\Say;
use App\Exceptions\RuleViolation;
use App\Models\Meeting;
use App\Models\OutboxMessage;
use App\Models\Workspace;
use App\Services\Booking\BookCustomer;
use App\Services\Booking\BookingSettings;
use App\Services\Booking\CustomerMail;
use App\Services\Booking\Slots;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * The public booking page: anyone with the link may pick a free time. Nothing about other customers or other times is ever shown, only which times are free.
 * A customer manages their own booking through a signed link from their email, which works for that one meeting only.
 */
class PublicBookingController extends Controller
{
    private function headers(): array
    {
        return ['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store'];
    }

    private function unavailable(): Response
    {
        return response()->view('book.unavailable')->setStatusCode(404)->withHeaders($this->headers());
    }

    private function workspace(string $slug): ?Workspace
    {
        $w = Workspace::where('slug', $slug)->first();

        return $w && $w->isActive() ? $w : null;
    }

    public function show(string $slug): Response
    {
        $w = $this->workspace($slug);
        if (! $w) {
            return $this->unavailable();
        }

        return app(CurrentWorkspace::class)->runAs($w, function () use ($w, $slug) {
            $settings = app(BookingSettings::class);
            if (! $settings->enabled() || $w->isReadOnly()) {
                return $this->unavailable();
            }

            return response()->view('book.page', ['w' => $w, 'slug' => $slug, 'settings' => $settings, 'days' => app(Slots::class)->open(), 'time' => app(WorkspaceTime::class),
                'brand' => app(\App\Services\Engage\EngageSettings::class)->brand()])->withHeaders($this->headers());
        });
    }

    public function store(Request $request, string $slug): RedirectResponse|Response
    {
        $w = $this->workspace($slug);
        if (! $w) {
            return $this->unavailable();
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:300'],
            'slot' => ['required', 'string', 'max:40'],
            'agree' => ['accepted'],
            'website' => ['nullable', 'string', 'max:200'],
        ], ['agree.accepted' => 'Please tick the box so we may contact you about this booking.', 'slot.required' => __('Please choose a time.')], ['name' => 'name', 'email' => 'email address', 'phone' => 'phone number', 'note' => 'note']);

        if (filled($data['website'] ?? null)) {   // a hidden field only robots fill in: look as if it worked, store nothing
            return redirect()->route('book.page', $slug)->with('status', __('Thank you.'));
        }
        try {
            $start = Carbon::createFromFormat('Y-m-d\TH:i:s\Z', $data['slot'], 'UTC');
            if (! $start || $start->format('Y-m-d\TH:i:s\Z') !== $data['slot']) {
                throw new \InvalidArgumentException;
            }
        } catch (\Throwable) {
            return back()->withInput()->withErrors(['slot' => 'Please choose a time from the list.']);
        }

        try {
            $meeting = app(CurrentWorkspace::class)->runAs($w, fn () => app(BookCustomer::class)->handle($start, ['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'note' => $data['note'] ?? null]));
        } catch (RuleViolation $e) {
            return back()->withInput()->withErrors(['slot' => $e->getMessage()]);
        }

        return redirect(CustomerMail::manageUrl($meeting))->with('booked', true);
    }

    public function manage(Request $request, string $meeting): Response
    {
        return $this->withMeeting($meeting, function (Meeting $m, Workspace $w) use ($request) {
            return response()->view('book.manage', ['m' => $m, 'w' => $w, 'time' => app(WorkspaceTime::class), 'brand' => app(\App\Services\Engage\EngageSettings::class)->brand(),
                'cancelUrl' => URL::signedRoute('book.cancel', ['meeting' => $m->uuid]), 'booked' => (bool) $request->session()->get('booked'), 'slug' => $w->slug,
                'canCancel' => $m->isOpen() && $m->starts_at->isFuture()])->withHeaders($this->headers());
        });
    }

    public function cancel(string $meeting): RedirectResponse|Response
    {
        return $this->withMeeting($meeting, function (Meeting $m, Workspace $w) {
            if ($m->isOpen() && $m->starts_at->isFuture()) {
                $m->update(['status' => 'cancelled', 'outcome' => 'Cancelled by the customer']);
                $lead = $m->lead;
                $lead->record('meeting_cancelled', Say::t(':name cancelled ":title" (:when) using the link in their email.', ['name' => $lead->fullName(), 'title' => (string) $m->title, 'when' => app(WorkspaceTime::class)->show($m->starts_at)]), ['meeting' => $m->uuid]);
                if ($m->owner?->email) {
                    OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $m->owner->email, 'subject' => "Booking cancelled: {$lead->fullName()}",
                        'body' => "{$lead->fullName()} cancelled \"{$m->title}\" for ".app(WorkspaceTime::class)->show($m->starts_at).'. The time is free again.']);
                }
                app(CustomerMail::class)->cancelled($m, $lead);
            }

            return redirect(CustomerMail::manageUrl($m));
        });
    }

    /** Opens the meeting named by a signed link inside its own workspace, or answers "not available". */
    private function withMeeting(string $uuid, callable $then): mixed
    {
        $m = Meeting::withoutGlobalScope('workspace')->where('uuid', $uuid)->where('booked_via', 'page')->first();
        $w = $m?->workspace_id ? Workspace::find($m->workspace_id) : null;
        if (! $m || ! $w) {
            return $this->unavailable();
        }

        return app(CurrentWorkspace::class)->runAs($w, function () use ($m, $w, $then) {
            $m = Meeting::with(['lead', 'owner'])->find($m->id);

            return $m ? $then($m, $w) : $this->unavailable();
        });
    }
}
