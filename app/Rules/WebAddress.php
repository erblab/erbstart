<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Addresses that are safe to put on a page. Anything else, "javascript:" above all, is refused.
 */
class WebAddress implements ValidationRule
{
    public const SCHEMES = ['https', 'http', 'mailto', 'tel', 'sip', 'ftp', 'ftps'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail(__('This address cannot be saved. It has to start with one of these: :schemes', ['schemes' => implode(', ', self::SCHEMES)]));
        }
    }

    public static function isValid(string $value): bool
    {
        // Browsers drop control characters from an address, so "java\nscript:" would work as "javascript:".
        if (preg_match('/[\x00-\x20\x7F]/', $value) || ! preg_match('~^([a-z]+):(.+)$~iD', $value, $match) || ! in_array(strtolower($match[1]), self::SCHEMES, true)) {
            return false;
        }

        return ! in_array(strtolower($match[1]), ['https', 'http', 'ftp', 'ftps'], true)
            || preg_match('~^//[^/?#\\\\]+~', $match[2]) === 1;
    }
}
