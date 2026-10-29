<?php

namespace App\Http\Requests\Crm;

use App\Http\Requests\Concerns\ScopesToWorkspace;
use App\Models\Deal;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DealRequest extends FormRequest
{
    use ScopesToWorkspace;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'amount' => ['nullable', 'regex:/^\d{1,3}(,?\d{3})*(\.\d{1,2})?$|^\d+(\.\d{1,2})?$/', 'max:15'],
            'currency' => ['required', Rule::in(Deal::CURRENCIES)],
            'expected_close_on' => ['nullable', 'date'],
            'stage_id' => ['nullable', $this->inWorkspace('pipeline_stages')],
            'contact_id' => ['nullable', $this->inWorkspace('contacts')],
            'company_id' => ['nullable', $this->inWorkspace('companies')],
            'owner_id' => ['nullable', $this->inWorkspace('owners')],
            'lost_reason' => ['nullable', 'string', 'max:190'],
        ];
    }

    public function messages(): array
    {
        return ['amount.regex' => 'Enter the amount as a number, for example 12500 or 12,500.50.'];
    }

    /** @return array<string,mixed> attributes ready to store (amount in cents) */
    public function dealAttributes(): array
    {
        $data = $this->validated();
        $data['amount_cents'] = Money::toCents($data['amount'] ?? null);
        unset($data['amount']);

        return $data;
    }
}
