<?php

namespace App\Http\Requests\Leads;

use App\Http\Requests\Concerns\ScopesToWorkspace;
use App\Models\Lead;
use App\Models\LeadImport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Which file column holds which lead field, and what to do about people who are already leads. */
class MapLeadImportRequest extends FormRequest
{
    use ScopesToWorkspace;

    public function rules(): array
    {
        return [
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:190'],
            'duplicates' => ['required', Rule::in(array_keys(LeadImport::POLICIES))],
            'owner_id' => ['nullable', $this->inWorkspace('owners')],
            'temperature' => ['nullable', Rule::in(Lead::TEMPERATURES)],
            'start_clock' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $import = $this->route('import');
            $mapping = array_filter((array) $this->input('mapping'), fn ($c) => $c !== null && $c !== '');

            foreach ($mapping as $target => $column) {
                if (! array_key_exists($target, LeadImport::targets())) {
                    $v->errors()->add('mapping', "Unknown field: {$target}.");
                } elseif (! in_array($column, $import->headers, true)) {
                    $v->errors()->add('mapping', "The file has no column called {$column}.");
                }
            }
            if (! isset($mapping['name']) && ! isset($mapping['first_name']) && ! isset($mapping['last_name'])) {
                $v->errors()->add('mapping', 'Choose a column for the name (full name, or first and last name).');
            }
            if (! isset($mapping['email']) && ! isset($mapping['phone'])) {
                $v->errors()->add('mapping', 'Choose a column for the email address or the phone number.');
            }
        });
    }

    /** @return array<string,string> only the fields that were given a column */
    public function mapping(): array
    {
        return array_filter((array) $this->validated('mapping'), fn ($c) => $c !== null && $c !== '');
    }
}
