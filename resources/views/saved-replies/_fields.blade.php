{{-- The fields of a saved reply. $reply is an existing reply, or a new one holding the starting values. --}}
<div class="flex flex-col gap-4">
    <x-ui.f-input name="title" label="{{ __('Name') }}" required maxlength="60" :value="$reply->title" placeholder="{{ __('Thanks, can we call you?') }}" hint="2 to 60 characters. Your team sees this name in the list when replying."/>
    <x-ui.f-select name="channel" label="{{ __('Where it can be used') }}" required>
        @foreach (\App\Models\SavedReply::CHANNELS as $key => $label)<option value="{{ $key }}" @selected(old('channel', $reply->channel ?: 'any') === $key)>{{ $label }}</option>@endforeach
    </x-ui.f-select>
    <x-ui.f-input name="subject" label="{{ __('Email subject (optional)') }}" maxlength="150" :value="$reply->subject" placeholder="Thanks for contacting {business}" hint="{{ __('Only used for email. Leave it empty and type the subject when you send.') }}"/>
    <x-ui.f-area name="body" label="{{ __('Text') }}" required rows="6" maxlength="1000" :value="$reply->body" hint="Up to 1,000 characters. You can use {first_name}, {name}, {my_name} and {business}: each is filled in for the person you are writing to."/>
</div>
