<?php

namespace App\Rules;

use App\Support\FormattedText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The links inside a formatted text can only have addresses that a link of its own could have.
 */
class SafeLinks implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (is_string($value) ? FormattedText::addresses($value) : [] as $address) {
            (new WebAddress)->validate($attribute, $address, $fail);
        }
    }
}
