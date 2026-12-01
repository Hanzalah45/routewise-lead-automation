<?php

namespace App\Http\Requests\Leads;

use Illuminate\Foundation\Http\FormRequest;

class UploadLeadImportRequest extends FormRequest
{
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:2048']];
    }

    public function messages(): array
    {
        return ['file.mimes' => __('Upload a .csv or .xlsx file. Older .xls files: use Save as and choose CSV or .xlsx.'), 'file.max' => __('The file is larger than 2 MB. Split it into smaller files.')];
    }
}
