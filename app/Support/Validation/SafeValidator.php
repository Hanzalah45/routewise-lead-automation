<?php

namespace App\Support\Validation;

use Illuminate\Validation\Validator;

/**
 * A validator that never sends text like "x" to an integer id column. SQLite and MySQL quietly treat it as 0 and find nothing; PostgreSQL raises an error,
 * which would turn a mistyped form value into a server error. Here a non-numeric id simply fails the "exists" rule, on every database.
 */
class SafeValidator extends Validator
{
    public function validateExists($attribute, $value, $parameters)
    {
        $column = $parameters[1] ?? null;
        if ($column === 'id') {
            foreach ((array) $value as $v) {
                if (! is_int($v) && ! (is_string($v) && ctype_digit($v) && strlen($v) <= 18)) {
                    return false;
                }
            }
        }

        return parent::validateExists($attribute, $value, $parameters);
    }
}
