<?php

namespace App\Http\Requests\Concerns;

/** Email addresses are compared lower-cased and trimmed everywhere, so "Ana@X.com " and "ana@x.com" are the same person. */
trait NormalisesEmail
{
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
    }
}
