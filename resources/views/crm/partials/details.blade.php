{{-- The workspace's own fields on one contact or deal ($record), saved to $action. Anyone who can work CRM records edits them here; viewers read them. --}}
@php
    $fields = \App\Models\CustomField::orderBy('position')->orderBy('id')->get();
    $canDetail = auth()->user()->canAct();
    $stored = $record->custom ?? [];
@endphp
@if ($fields->isNotEmpty())
<section class="mb-8" aria-label="{{ __('Details') }}">
    <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Details') }}</h2>
    @if ($canDetail)
        <form method="post" action="{{ $action }}" novalidate class="mt-2 grid gap-3">@csrf
            @foreach ($fields as $f)
                @php
                    $name = "custom[{$f->id}]";
                    $val = session()->hasOldInput() ? old("custom.{$f->id}") : ($stored[(string) $f->id] ?? '');
                    $err = $errors->first("custom.{$f->id}");
                    $cls = 'h-10 w-full rounded-xl border bg-surface px-3 text-[14px] outline-none transition focus:border-accent '.($err ? 'border-late' : 'border-line');
                @endphp
                <div>
                    <label for="cf-{{ $routeBase }}-{{ $f->id }}" class="mb-1 block text-[12.5px] font-medium text-ink-2">{{ $f->name }}</label>
                    @if ($f->kind === 'choice')
                        <select id="cf-{{ $routeBase }}-{{ $f->id }}" name="{{ $name }}" class="{{ $cls }}" @if ($err) aria-invalid="true" @endif>
                            <option value="">{{ __('Not set') }}</option>
                            @foreach ((array) $f->options as $opt)<option value="{{ $opt }}" @selected((string) $val === (string) $opt)>{{ $opt }}</option>@endforeach
                            @if ($val !== '' && $val !== null && ! in_array($val, (array) $f->options, true))<option value="{{ $val }}" selected>{{ $val }} (no longer in the list)</option>@endif
                        </select>
                    @elseif ($f->kind === 'yes_no')
                        <select id="cf-{{ $routeBase }}-{{ $f->id }}" name="{{ $name }}" class="{{ $cls }}" @if ($err) aria-invalid="true" @endif>
                            <option value="">{{ __('Not set') }}</option>
                            <option value="1" @selected((string) $val === '1')>{{ __('Yes') }}</option>
                            <option value="0" @selected((string) $val === '0')>{{ __('No') }}</option>
                        </select>
                    @elseif ($f->kind === 'date')
                        <input id="cf-{{ $routeBase }}-{{ $f->id }}" type="date" name="{{ $name }}" value="{{ $val }}" class="{{ $cls }}" @if ($err) aria-invalid="true" @endif>
                    @else
                        <input id="cf-{{ $routeBase }}-{{ $f->id }}" type="text" name="{{ $name }}" value="{{ $val }}" maxlength="{{ $f->kind === 'number' ? 20 : \App\Models\CustomField::TEXT_MAX }}" @if ($f->kind === 'number') inputmode="decimal" @endif autocomplete="off" class="{{ $cls }}" @if ($err) aria-invalid="true" @endif>
                    @endif
                    @if ($err)<p class="mt-1 text-[12.5px] text-late">{{ $err }}</p>@endif
                </div>
            @endforeach
            <div><button type="submit" class="h-10 rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Save details') }}</button></div>
        </form>
    @else
        <dl class="mt-2 grid gap-2">
            @foreach ($fields as $f)<div><dt class="text-[12.5px] text-ink-3">{{ $f->name }}</dt><dd class="text-[14px]">{{ $f->show($stored[(string) $f->id] ?? null) ?: 'Not set' }}</dd></div>@endforeach
        </dl>
    @endif
</section>
@endif
