<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\Concerns\NormalisesEmail;
use App\Models\ContactRequest;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactRequestForm extends FormRequest
{
    use NormalisesEmail;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'company' => ['nullable', 'string', 'max:160'],
            'team_size' => ['nullable', Rule::in(array_keys(Workspace::TEAM_SIZES))],
            'interest' => ['required', Rule::in(array_keys(ContactRequest::INTERESTS))],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'consent' => ['accepted'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'your name', 'email' => 'email', 'interest' => 'topic', 'message' => 'message', 'team_size' => 'team size'];
    }

    public function messages(): array
    {
        return ['message.min' => __('Please write at least 10 characters so we can help.'), 'interest.required' => __('Choose what you would like.'), 'consent.accepted' => 'Please confirm we may use these details to reply to you.'];
    }

    /** A form rendered more than a day ago: a real person who left the tab open. */
    public function isStale(): bool
    {
        $renderedAt = (int) $this->input('rendered_at');

        return $renderedAt > 0 && (time() - $renderedAt) > 86400;
    }

    /** The hidden "website" field is a honeypot: people leave it empty, form-filling bots do not. A form submitted within three seconds of being rendered, or one that is a day old, is not a person at a keyboard. */
    public function looksAutomated(): bool
    {
        if (filled($this->input('hp_website'))) {
            return true;
        }
        $renderedAt = (int) $this->input('rendered_at');

        return $renderedAt <= 0 || (time() - $renderedAt) < 3;
    }
}
