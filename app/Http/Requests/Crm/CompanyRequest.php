<?php

namespace App\Http\Requests\Crm;

use App\Http\Requests\Concerns\ScopesToWorkspace;
use App\Support\Countries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyRequest extends FormRequest
{
    use ScopesToWorkspace;

    protected function prepareForValidation(): void
    {
        $domain = filled($this->input('domain')) ? mb_strtolower(trim((string) $this->input('domain'))) : null;
        $domain = $domain ? preg_replace('#^(https?://)?(www\.)?#', '', rtrim($domain, '/')) : null;
        $this->merge(['domain' => $domain, 'country' => filled($this->input('country')) ? strtoupper((string) $this->input('country')) : null]);
    }

    public function rules(): array
    {
        $current = $this->route('company');

        return [
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'domain' => ['nullable', 'string', 'max:190', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/', $this->uniqueInWorkspace('companies', 'domain', $current?->id)],
            'industry' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', Rule::in(array_keys(Countries::all()))],
            'owner_id' => ['nullable', $this->inWorkspace('owners')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['domain.unique' => 'A company with this web domain already exists.', 'domain.regex' => 'Enter a web domain such as example.com.'];
    }
}
