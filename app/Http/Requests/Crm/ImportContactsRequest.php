<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class ImportContactsRequest extends FormRequest
{
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024']];
    }

    public function messages(): array
    {
        return ['file.mimes' => __('Upload a .csv file.'), 'file.max' => __('The file is larger than 1 MB. Split it into smaller files.')];
    }
}
