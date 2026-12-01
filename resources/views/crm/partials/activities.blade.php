{{-- Notes, calls and tasks for a contact or deal. $subject is the record; $action is the form target. --}}
@php
    $canAct = auth()->user()->canAct();
    $field = 'h-10 rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition focus:border-accent';
@endphp
<section aria-label="{{ __('Activity') }}" class="min-w-0">
    @if ($canAct)
        <form method="post" action="{{ $action }}" novalidate class="rounded-2xl border border-line bg-surface p-3 focus-within:border-accent" x-data="busyForm" @submit="start" data-busy="Adding…">
            @csrf
            <label for="body" class="sr-only">{{ __('Details') }}</label>
            <textarea id="body" name="body" rows="2" maxlength="2000" required placeholder="{{ __('Write a note, log a call or plan a task…') }}" class="w-full resize-none bg-transparent px-1 py-1 text-[14.5px] outline-none placeholder:text-ink-3">{{ old('body') }}</textarea>
            @error('body')<p class="px-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
            <div class="flex flex-wrap items-center gap-2 pt-1">
                <label for="kind" class="sr-only">{{ __('Type') }}</label>
                <select id="kind" name="kind" class="{{ $field }}">@foreach (\App\Models\Activity::KINDS as $key => $label)<option value="{{ $key }}" @selected(old('kind', 'note') === $key)>{{ $label }}</option>@endforeach</select>
                <label for="due_at" class="sr-only">{{ __('Due (tasks)') }}</label>
                <input id="due_at" type="datetime-local" name="due_at" value="{{ old('due_at') }}" title="{{ __('Due, for tasks') }}" class="{{ $field }} text-[13.5px]">
                <button type="submit" class="ms-auto h-9 rounded-lg bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90">{{ __('Add') }}</button>
            </div>
            @error('due_at')<p class="px-1 pt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
        </form>
    @endif

    <h2 class="mt-8 text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Activity') }}</h2>
    @if ($subject->activities->isEmpty())
        <p class="mt-4 text-[14px] text-ink-3">{{ __('Nothing recorded yet.') }}</p>
    @else
        <ol class="mt-5 grid gap-5">
            @foreach ($subject->activities as $a)
                <li class="flex items-start gap-4">
                    <span class="mt-0.5 shrink-0 rounded-md bg-surface-3 px-2 py-1 text-[11.5px] font-medium text-ink-2">{{ \App\Models\Activity::KINDS[$a->kind] ?? $a->kind }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="text-[14.5px] leading-relaxed {{ $a->completed_at ? 'text-ink-3 line-through' : 'text-ink' }}">{{ $a->body }}</p>
                        <p class="mt-0.5 text-[12.5px] text-ink-3">{{ $a->user?->name ?? 'System' }} · {{ $a->created_at->diffForHumans() }}@if ($a->isTask() && $a->due_at) · due {{ app(\App\Support\WorkspaceTime::class)->show($a->due_at, 'j M, H:i') }}@if ($a->isOverdue()) <span class="font-medium text-late">{{ __('overdue') }}</span>@endif @endif</p>
                    </div>
                    @if ($a->isTask() && $canAct)
                        <form method="post" action="{{ route('activities.toggle', $a) }}">@csrf<button type="submit" class="h-8 rounded-lg border border-line px-3 text-[12.5px] font-medium text-ink-2 transition hover:bg-surface-2">{{ $a->completed_at ? 'Reopen' : 'Done' }}</button></form>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</section>
