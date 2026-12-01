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

    /** People type 12,500 or 12 500 or 12'500 (and lakh grouping, 12,34,567): the separators are dropped before the number is checked. */
    protected function prepareForValidation(): void
    {
        $amount = $this->input('amount');
        if (is_string($amount)) {
            $this->merge(['amount' => preg_replace('/[,\s\x{00A0}\x{2019}\']/u', '', $amount)]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/', 'max:16',
                fn ($attribute, $value, $fail) => is_string($value) && strlen(explode('.', $value)[0]) > 12 ? $fail('The amount can have at most 12 digits before the decimal point.') : null],
            'amount_status' => ['nullable', Rule::in(['estimated', 'confirmed'])],
            'currency' => ['required', Rule::in(Deal::CURRENCIES)],
            'expected_close_on' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'stage_id' => ['nullable', $this->inWorkspace('pipeline_stages')],
            'contact_id' => ['nullable', $this->inWorkspace('contacts')],
            'company_id' => ['nullable', $this->inWorkspace('companies')],
            'owner_id' => ['nullable', $this->inWorkspace('owners')],
            'lost_reason' => ['nullable', 'string', 'max:190'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'deal name', 'amount' => 'amount', 'amount_status' => 'amount type', 'currency' => 'currency', 'expected_close_on' => 'expected close date', 'stage_id' => 'stage', 'contact_id' => 'contact', 'company_id' => 'company', 'owner_id' => 'owner', 'lost_reason' => 'reason for losing'];
    }

    public function messages(): array
    {
        return [
            'amount.regex' => __('Enter the amount as a positive number, for example 12500 or 12,500.50: no letters, no minus sign, at most two decimals. Commas and spaces are fine.'),
            'expected_close_on.date_format' => __('Enter the expected close date as year-month-day, for example 2026-12-31.'),
            'expected_close_on.after' => 'Choose an expected close date after the year 2000.',
            'expected_close_on.before' => 'Choose an expected close date before the year 2100.',
            'contact_id.exists' => __('Pick a contact from the list, or clear the box.'),
            'company_id.exists' => __('Pick a company from the list, or clear the box.'),
            'stage_id.exists' => __('Choose a stage from the list.'),
            'owner_id.exists' => __('Choose an owner from the list.'),
        ];
    }
    /** @return array<string,mixed> attributes ready to store (amount in cents) */
    public function dealAttributes(): array
    {
        $data = $this->validated();
        $data['amount_cents'] = Money::toCents($data['amount'] ?? null);
        // No amount means no status. An amount with no status given is an estimate: confirmation is always a deliberate choice.
        $data['amount_status'] = $data['amount_cents'] === null ? null : ($data['amount_status'] ?? 'estimated');
        unset($data['amount']);

        return $data;
    }
}
