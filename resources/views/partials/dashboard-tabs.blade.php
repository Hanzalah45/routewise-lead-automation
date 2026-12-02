{{-- "Overview" for the workspace, "My work" for the person's own figures. Shown only to someone who has a lead owner profile. --}}
@if ($mineId)
    <nav class="flex shrink-0 gap-1 border-t border-line px-5 pt-3 text-[13.5px] md:px-8" aria-label="{{ __('Dashboard') }}">
        @foreach (['overview' => __('Overview'), 'mine' => __('My work')] as $key => $label)
            <a href="{{ route('dashboard', ['view' => $key]) }}" @if($on === $key) aria-current="page" @endif
               class="rounded-lg px-3 py-1.5 font-medium {{ $on === $key ? 'bg-surface-3 text-ink' : 'text-ink-3 hover:bg-surface-2 hover:text-ink' }}">{{ $label }}</a>
        @endforeach
    </nav>
@endif
