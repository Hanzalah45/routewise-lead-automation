@extends('layouts.shell')
@section('title', __('Settings'))

@php
    $ic = [
        'plug' => 'M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0V8ZM12 17v4',
        'globe' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM3 12h18M12 3c2.5 2.7 3.8 5.7 3.8 9s-1.3 6.3-3.8 9c-2.5-2.7-3.8-5.7-3.8-9S9.5 5.7 12 3Z',
        'down' => 'M12 4v14m0 0-5-5m5 5 5-5',
        'send' => 'm4 12 16-8-6 16-3-7-7-1Z',
        'clock' => 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'sliders' => 'M4 7h9m4 0h3M4 17h3m4 0h9M15 4v6M9 14v6',
        'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM5 20a7 7 0 0 1 14 0',
        'people' => 'M16 19v-1a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v1M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM20 19v-1a4 4 0 0 0-3-3.9M16 4.2a3.5 3.5 0 0 1 0 6.6',
        'board' => 'M4 5h4v14H4zM10 5h4v9h-4zM16 5h4v5h-4z',
        'card' => 'M3 7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7ZM3 10h18',
        'building' => 'M4 21V5a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v16M14 9h5a1 1 0 0 1 1 1v11M3 21h18M8 8h2M8 12h2M8 16h2',
        'lock' => 'M6 11h12v9H6zM8 11V8a4 4 0 0 1 8 0v3',
        'chev' => 'm9 6 6 6-6 6',
        'bell' => 'M18 9a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8ZM10 21h4',
        'route' => 'M6 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM18 9a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM8 17h5a3 3 0 0 0 0-6h-2a3 3 0 0 1 0-6h5',
    ];
    $groups = [
        ['Connect your tools', [
            ['plug', 'Integrations', 'Phone, WhatsApp, email and Slack.', route('integrations.index'), true],
            ['plug', 'Calls', 'Calls from your phone system, call scorecards and call rules.', route('calls.index'), true],
            ['globe', 'Lead sources', 'Where your leads come from, and their addresses.', route('sources.index'), true],
            ['down', 'Deliveries', 'Every request that reached HizFlow, including ones it turned away.', route('deliveries.index'), true],
            ['send', 'Outbox', 'Messages and alerts HizFlow sent or tried to send.', route('outbox.index'), true],
        ]],
        ['How leads are handled', [
            ['clock', 'Response time', 'How fast a first reply is expected, and what happens when it is missed.', route('engage.settings'), true],
            ['route', 'Assignment', 'Who gets the next lead, and why. Try a country and see.', route('assignment.show'), true],
            ['bell', 'Alerts', 'Who is told when a lead arrives or nobody answers, and where.', route('alerts.edit'), true],
            ['sliders', 'Scoring rules', 'How a lead becomes hot, warm or cold.', route('scoring.index'), true],
            ['send', 'Saved replies', 'Wording your team uses again and again, ready to put in a message.', route('saved-replies.index'), true],
            ['plug', 'API tokens', 'Keys for your own tools to use the HizFlow API, and its reference.', route('api-tokens.index'), $manage],
            ['sliders', 'Your other tools', 'Send a copy of every new lead to your own HubSpot, Pipedrive or Google Sheet.', route('connectors.index'), $manage],
            ['board', 'Booking page', 'A link where customers pick a free time, with confirmation and reminders.', route('booking.settings'), $manage],
            ['send', 'Reviews', 'Your Google review link and the wording for asking happy customers.', route('reviews.settings'), $manage],
            ['board', 'Tags', 'Labels your team puts on leads, like VIP or Quote sent. Rename or delete them.', route('tags.index'), auth()->user()->canAct()],
            ['lock', 'Do not contact', 'People who asked to be left alone. Nothing is sent to them, and new enquiries from them are held.', route('contact-blocks.index'), auth()->user()->canAct()],
            ['sliders', 'Your own fields', 'Details you want on every lead, like service needed or postcode.', route('custom-fields.index'), $manage],
            ['user', 'Lead owners', 'The people leads are given to, and for which countries.', route('owners.index'), true],
            ['board', 'Pipeline stages', 'The steps a deal moves through.', route('pipeline.edit'), $manage],
        ]],
        ['Your team and plan', [
            ['people', 'People and roles', 'Who can do what in this workspace.', route('members.index'), $manage],
            ['people', 'Custom roles', 'Make your own roles, like Sales rep or Reports only.', route('roles.index'), $manage],
            ['people', 'Teams', 'Group people and decide what each team sees.', route('teams.index'), $manage],
            ['board', 'Trash', 'Contacts, companies and deals you deleted, kept for 30 days so you can bring them back.', route('trash.index'), auth()->user()->canAct()],
            ['lock', 'Privacy requests', 'Find, download or erase everything held about one person who asked.', route('privacy.index'), $manage],
            ['building', 'Workspace', 'Name, country, time zone and who sees which leads.', route('workspace.edit'), $manage],
            ['card', 'Plan and usage', 'Your plan, limits and usage.', route('billing.show'), $manage],
        ]],
        ['Your account', [
            ['lock', 'Security', 'Two-step sign-in, and a copy of your own data.', route('security.show'), true],
            ['bell', 'My calendar', 'Show your meetings in Google, Outlook or Apple Calendar, kept up to date.', route('calendar.settings'), true],
            ['bell', 'Phone app', 'Put HizFlow on your home screen so it opens like an app.', route('phone-app'), true],
            ['bell', 'My alerts', 'Quiet hours, and which courtesy emails you want. Deadline alerts are never switched off.', route('my-alerts.edit'), true],
        ]],
    ];
    $more = [
        ['Contacts', route('contacts.index'), true], ['Companies', route('companies.index'), true],
        ['Mentions', route('mentions.index'), true], ['Calendar', route('calendar.month'), true], ['Meetings', route('meetings.index'), true], ['Follow-ups', route('followups.index'), true], ['Coaching', route('coaching.index'), true],
        ['Monday report (missed leads)', route('reports.leakage'), true], ['Automations', route('automations.index'), true], ['Pipeline report', route('reports.pipeline'), true], ['Source report', route('reports.sources'), true],
        ['Call report', route('reports.calls'), $review], ['Call settings and scorecards', route('calls.index'), true], ['Demo CRM sandbox', route('mock-crm.index'), config('routewise.crm.driver') === 'mock'],
        ['Audit log', route('audit.index'), $manage], ['Dashboard (14-day summary)', route('dashboard'), true],
    ];
@endphp

@section('content')
<div class="min-h-0 flex-1 overflow-y-auto">
    <header class="px-5 pt-6 pb-5 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Settings') }}</h1>
        <p class="mt-1 text-[14px] text-ink-2">{{ __('Everything else in HizFlow lives here, grouped by what you are trying to do.') }}</p>
    </header>

    <div class="grid gap-x-10 gap-y-9 border-t border-line px-5 py-7 md:px-8 lg:grid-cols-2">
        @foreach ($groups as [$title, $items])
            @php($visible = collect($items)->filter(fn ($i) => $i[4]))
            @continue($visible->isEmpty())
            <section aria-label="{{ $title }}">
                <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ $title }}</h2>
                <ul class="mt-3" role="list">
                    @foreach ($visible as [$icon, $name, $desc, $href])
                        <li>
                            <a href="{{ $href }}" class="group flex items-center gap-4 rounded-xl px-3 py-3 transition-colors hover:bg-surface-2">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-surface-3 text-ink-2 transition group-hover:bg-accent-soft group-hover:text-accent">
                                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic[$icon] }}"/></svg>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-[14.5px] font-medium">{{ $name }}</span>
                                    <span class="block text-[13px] text-ink-3">{{ $desc }}</span>
                                </span>
                                <svg viewBox="0 0 24 24" class="size-4 shrink-0 text-ink-3 transition group-hover:translate-x-0.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic['chev'] }}"/></svg>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>

    <details class="border-t border-line px-5 py-6 md:px-8">
        <summary class="cursor-pointer text-[13.5px] font-medium text-ink-2 hover:text-ink">{{ __('More tools') }}</summary>
        <p class="mt-2 text-[13px] text-ink-3">{{ __('More screens: contacts, companies, reports and logs.') }}</p>
        <ul class="mt-4 grid gap-x-8 gap-y-1 sm:grid-cols-2 lg:grid-cols-3" role="list">
            @foreach (collect($more)->filter(fn ($m) => $m[2]) as [$name, $href])
                <li><a href="{{ $href }}" class="block rounded-lg px-3 py-2 text-[13.5px] text-ink-2 transition hover:bg-surface-2 hover:text-ink">{{ $name }}</a></li>
            @endforeach
        </ul>
    </details>

    <div class="border-t border-line px-5 py-6 md:px-8">
        <p class="text-[13px] text-ink-3">{{ __('Signed in as') }} <b class="font-medium text-ink-2">{{ auth()->user()->email }}</b></p>
        <form method="post" action="{{ route('logout') }}" class="mt-3">@csrf
            <button type="submit" class="inline-flex h-10 items-center rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Sign out') }}</button>
        </form>
    </div>
</div>
@endsection
