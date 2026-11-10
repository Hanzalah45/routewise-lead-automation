<?php

namespace App\Http\Requests\Crm;

use App\Http\Requests\Concerns\ScopesToWorkspace;
use App\Support\Countries;
use App\Http\Requests\Concerns\ReadsText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyRequest extends FormRequest
{
    use ReadsText, ScopesToWorkspace;

    protected function prepareForValidation(): void
    {
        $domain = $this->text('domain') !== null ? mb_strtolower((string) $this->text('domain')) : null;
        $domain = $domain ? preg_replace('#^(https?://)?(www\.)?#', '', rtrim($domain, '/')) : null;
        $this->merge(['domain' => $domain, 'country' => $this->text('country') !== null ? strtoupper((string) $this->text('country')) : null]);
    }

    public function rules(): array
    {
        $current = $this->route('company');

        return [
            'name' => ['required', 'string', 'min:2', 'max:160', $this->uniqueInWorkspace('companies', 'name', $current?->id)],
            'domain' => ['nullable', 'string', 'max:190', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/', $this->uniqueInWorkspace('companies', 'domain', $current?->id)],
            'industry' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', Rule::in(array_keys(Countries::all()))],
            'owner_id' => ['nullable', $this->inWorkspace('owners')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'A company with this name already exists. Open it instead of adding it again.', 'domain.unique' => 'A company with this web domain already exists.', 'domain.regex' => 'Enter a web domain such as example.com.'];
    }
}
