<?php

namespace App\Http\Requests\Concerns;

/** Reads a field as plain text. A list or other odd value sent to a text field counts as empty instead of crashing the request. */
trait ReadsText
{
    protected function text(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) && trim($value) !== '' ? trim(str_replace("\0", '', $value)) : null;
    }
}
