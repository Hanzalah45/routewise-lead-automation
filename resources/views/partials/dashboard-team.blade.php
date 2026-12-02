{{-- The team's figures. The controller sends them only to people who may read every lead. --}}
@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $short = $team['days']->labels('j M');
    $people = $team['people'];
@endphp
<div class="grid shrink-0 border-t border-line xl:grid-cols-2">
    <section class="min-w-0 px-5 py-6 md:px-8 xl:border-e xl:border-line">
        <h2 class="{{ $h }}">{{ __('Enquiries and first replies') }}</h2>
        <p class="mt-1 mb-4 text-[12.5px] text-ink-3">{{ __('Per day, last 14 days') }}</p>
        <x-chart.columns :labels="$team['days']->labels()" :short="$short" :summary="__('Enquiries received and first replies sent per day for the last 14 days')"
            :empty="__('No leads arrived in these 14 days.')"
            :series="[['name' => __('Received'), 'color' => 'bg-chart-1', 'values' => $team['received']], ['name' => __('First replies'), 'color' => 'bg-chart-3', 'values' => $team['answered']]]"/>
    </section>
    <section class="min-w-0 border-t border-line px-5 py-6 md:px-8 xl:border-t-0">
        <h2 class="{{ $h }}">{{ __('Deals by stage') }}</h2>
        <p class="mt-1 mb-4 text-[12.5px] text-ink-3">{{ __('How many deals are in each stage, and their value') }}</p>
        <x-chart.bars :rows="$team['stages']" :empty="__('No deals yet.')"/>
    </section>
</div>

<section class="shrink-0 border-t border-line px-5 py-6 md:px-8">
    <h2 class="{{ $h }}">{{ __('Team') }}</h2>
    <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Leads given in the last 14 days, and what is waiting now. Choose a name to see that person’s own dashboard.') }}</p>
    <div class="mt-3 overflow-x-auto rounded-2xl border border-line">
        <table class="w-full min-w-[760px] text-[13.5px]">
            <thead class="border-b border-line text-[12px] uppercase tracking-wide text-ink-3">
                <tr>
                    <th class="px-4 py-2.5 text-start font-medium">{{ __('Name') }}</th>
                    <th class="px-4 py-2.5 text-start font-medium">{{ __('Given') }}</th>
                    <th class="px-4 py-2.5 text-end font-medium">{{ __('Answered') }}</th>
                    <th class="px-4 py-2.5 text-end font-medium">{{ __('Within deadline') }}</th>
                    <th class="px-4 py-2.5 text-end font-medium">{{ __('Average first reply') }}</th>
                    <th class="px-4 py-2.5 text-end font-medium">{{ __('Overdue now') }}</th>
                    <th class="px-4 py-2.5 text-end font-medium">{{ __('Late follow-ups') }}</th>
                    <th class="px-4 py-2.5 text-end font-medium">{{ __('Open deals') }}</th>
                    <th class="px-4 py-2.5 text-end font-medium">{{ __('Won, 30 days') }}</th>
                </tr>
            </thead>
            <tbody>
                @php($most = max(1, collect($people)->max('given') ?? 0))
                @forelse ($people as $p)
                    <tr class="border-t border-line hover:bg-surface-2">
                        <td class="px-4 py-2.5"><a href="{{ route('dashboard', ['agent' => $p['id']]) }}" class="font-medium text-accent hover:underline">{{ $p['name'] }}</a></td>
                        <td class="px-4 py-2.5"><div class="flex items-center gap-2"><div class="h-2 w-24 overflow-hidden rounded-full bg-surface-3" aria-hidden="true"><div class="h-full rounded-full bg-chart-1" style="width: {{ round($p['given'] / $most * 100) }}%"></div></div><b class="clock">{{ number_format($p['given']) }}</b></div></td>
                        <td class="clock px-4 py-2.5 text-end">{{ number_format($p['answered']) }}</td>
                        <td class="clock px-4 py-2.5 text-end">{{ $p['within'] === null ? '—' : $p['within'].'%' }}</td>
                        <td class="clock px-4 py-2.5 text-end">{{ \App\Services\Engage\SlaMetrics::human($p['seconds']) }}</td>
                        <td class="clock px-4 py-2.5 text-end {{ $p['overdue'] ? 'font-semibold text-late' : '' }}">{{ number_format($p['overdue']) }}</td>
                        <td class="clock px-4 py-2.5 text-end {{ $p['late_follow_ups'] ? 'font-semibold text-warn' : '' }}">{{ number_format($p['late_follow_ups']) }}</td>
                        <td class="clock px-4 py-2.5 text-end">{{ number_format($p['open_deals']) }}</td>
                        <td class="clock px-4 py-2.5 text-end">{{ number_format($p['won']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-4 py-8 text-center text-ink-3">{{ __('No lead owners yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<div class="grid shrink-0 border-t border-line xl:grid-cols-2">
    <section class="min-w-0 px-5 py-6 md:px-8 xl:border-e xl:border-line">
        <h2 class="{{ $h }}">{{ __('Why leads were closed') }}</h2>
        <p class="mt-1 mb-4 text-[12.5px] text-ink-3">{{ __('Last 30 days') }}</p>
        <x-chart.bars :rows="$team['outcomes']['closed']" color="bg-chart-2" :empty="__('No lead was closed in the last 30 days.')"/>
    </section>
    <section class="min-w-0 border-t border-line px-5 py-6 md:px-8 xl:border-t-0">
        <h2 class="{{ $h }}">{{ __('Meetings') }}</h2>
        <p class="mt-1 mb-4 text-[12.5px] text-ink-3">{{ __('Last 30 days and ahead') }}</p>
        <x-chart.bars :rows="$team['outcomes']['meetings']" color="bg-chart-3" :empty="__('No meetings yet.')"/>
    </section>
</div>
