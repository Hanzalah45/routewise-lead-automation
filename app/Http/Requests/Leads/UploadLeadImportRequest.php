<?php

namespace App\Http\Requests\Leads;

use Illuminate\Foundation\Http\FormRequest;

class UploadLeadImportRequest extends FormRequest
{
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']];
    }

    public function messages(): array
    {
        return ['file.mimes' => 'Upload a .csv file. In Excel or Sheets, use Save as or Download and choose CSV.', 'file.max' => 'The file is larger than 2 MB. Split it into smaller files.'];
    }
}
