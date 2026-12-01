{{-- The fields of a custom role. $role is an existing role, or a new one holding the starting values. --}}
@php($checked = fn (string $key) => (bool) old($key, $role->{$key}))
<div class="grid gap-4">
    <x-ui.f-input name="name" label="{{ __('Role name') }}" required maxlength="40" :value="$role->name" placeholder="{{ __('Sales rep') }}" hint="2 to 40 characters. People see this name on the People page."/>
    <x-ui.f-select name="base_role" label="{{ __('Starts from') }}" required hint="{{ __('The built-in role this one is built on. A custom role can never be an admin or an owner.') }}">
        @foreach (\App\Models\CustomRole::BASES as $key => $label)<option value="{{ $key }}" @selected(old('base_role', $role->base_role ?: 'member') === $key)>{{ $label }}</option>@endforeach
    </x-ui.f-select>
    <x-ui.f-select name="scope" label="{{ __('Leads they can read') }}" required hint="{{ __('Applies to leads, deals, contacts and companies.') }}">
        @foreach (\App\Models\CustomRole::SCOPES as $key => $label)<option value="{{ $key }}" @selected(old('scope', $role->scope ?: 'own') === $key)>{{ $label }}</option>@endforeach
    </x-ui.f-select>
    <fieldset>
        <legend class="mb-1 text-[13px] font-medium text-ink-2">{{ __('What else they may do') }}</legend>
        <p class="mb-2 text-[12.5px] text-ink-3">{{ __('Tick only what this role needs. A viewer cannot change anything, so only the export switch counts for a viewer.') }}</p>
        <div class="grid gap-1">
            @foreach (\App\Models\CustomRole::SWITCHES as $key => [$label, $hint])
                <label class="flex min-h-11 cursor-pointer items-start gap-3 py-2 md:min-h-0">
                    <input type="checkbox" name="{{ $key }}" value="1" @checked($checked($key)) class="mt-0.5 size-4 shrink-0 accent-[var(--accent)]">
                    <span><span class="block text-[14px] font-medium">{{ $label }}</span><span class="block text-[12.5px] text-ink-3">{{ $hint }}</span></span>
                </label>
            @endforeach
        </div>
    </fieldset>
</div>
