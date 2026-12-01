@props(['options', 'value'])
{{-- "Period: Last 30 days" dropdown that reloads the report. $options is days => text. --}}
<form method="get" class="flex items-center gap-2.5">
    <span class="text-[13px] text-ink-3">{{ __('Period') }}</span>
    <x-ui.pick name="days" label="{{ __('Period') }}" :options="$options" :value="(string) $value"/>
</form>
