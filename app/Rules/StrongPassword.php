<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * At least 14 characters and not a common password. No rule about capitals, digits or signs.
 *
 * Common passwords of this length are built from well-known pieces ("Password123456", "qwertyuiopasdf"), so the pieces
 * are taken out and something has to remain. Nothing is sent to an outside service.
 */
class StrongPassword implements ValidationRule
{
    public const MIN_LENGTH = 14;

    /** bcrypt ignores everything after this many bytes. */
    private const MAX_BYTES = 72;

    private const MIN_REMAINING = 5;

    private const COMMON_PIECES = [
        'correcthorsebatterystaple', 'administrator', 'rendszergazda', 'administration', 'changeme', 'password', 'passwort', 'passwd', 'welcome', 'iloveyou', 'trustno',
        'letmein', 'football', 'baseball', 'superman', 'princess', 'sunshine', 'starwars', 'whatever', 'computer', 'internet', 'erbstart', 'jelszo', 'szeretlek',
        'titkos', 'secret', 'dragon', 'monkey', 'master', 'shadow', 'admin', 'login', 'pass', 'user', 'root', 'test', 'demo',
    ];

    private const KEYBOARD_ROWS = ['1234567890', 'qwertyuiop', 'qwertzuiop', 'asdfghjkl', 'zxcvbnm', 'yxcvbnm', 'abcdefghijklmnopqrstuvwxyz', '1qaz2wsx3edc4rfv5tgb'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strlen($value) < self::MIN_LENGTH) {
            $fail(__('The password must be at least :min characters long.', ['min' => self::MIN_LENGTH]));
        } elseif (strlen($value) > self::MAX_BYTES || str_contains($value, "\0") || password_get_info($value)['algo'] !== null) {
            $fail(__('This password cannot be used because it is too long or contains unusual characters.'));
        } elseif (self::isCommon($value)) {
            $fail(__('This password is too common or too easy to guess. Several unrelated words make a good one.'));
        }
    }

    private static function isCommon(string $value): bool
    {
        $plain = (string) preg_replace('/\s+/', '', Str::lower(Str::ascii($value)));

        // The same few characters over and over.
        if (count(array_unique(str_split($plain))) < 5 || preg_match('/^(.{1,10}?)\1+.{0,3}$/', $plain)) {
            return true;
        }

        // "P@ssw0rd" is no better than "password".
        $unmasked = strtr(self::withoutKeyboardRows($plain), ['@' => 'a', '4' => 'a', '3' => 'e', '1' => 'i', '!' => 'i', '0' => 'o', '$' => 's', '5' => 's']);

        return self::remaining($plain) < self::MIN_REMAINING || self::remaining($unmasked) < self::MIN_REMAINING;
    }

    private static function remaining(string $text): int
    {
        $text = self::withoutKeyboardRows(str_replace(self::COMMON_PIECES, '', $text));

        // Years, dates and closing signs add next to nothing.
        return strlen((string) preg_replace('/(19|20)\d\d|\d+$|[^a-z0-9]/', '', $text));
    }

    private static function withoutKeyboardRows(string $text): string
    {
        foreach (self::KEYBOARD_ROWS as $row) {
            foreach ([$row, strrev($row)] as $keys) {
                for ($length = strlen($keys); $length >= 3; $length--) {
                    for ($start = 0; $start + $length <= strlen($keys); $start++) {
                        $text = str_replace(substr($keys, $start, $length), '', $text);
                    }
                }
            }
        }

        return $text;
    }
}
