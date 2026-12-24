<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Stops guessing passwords.
 *
 * The lock belongs to the pair of the account and the computer, so nobody can lock out someone else on purpose. A much
 * higher common limit per account stands against guessing from many computers. Both are counted on the server, so a new
 * session or missing cookies do not help. An account that does not exist behaves the same way.
 */
class LoginThrottle
{
    public const MAX_PER_PAIR = 10;

    public const MAX_PER_ACCOUNT = 100;

    public const SECONDS = 15 * 60;

    /**
     * Counts an attempt before the password is looked at, so parallel requests cannot slip through together.
     *
     * @return ?int seconds until the next attempt, or null when this one may go on
     */
    public static function attempt(string $username): ?int
    {
        // While a computer is locked its attempts no longer count for the account: alone it can never lock the account.
        foreach ([self::pairKey($username) => self::MAX_PER_PAIR, self::accountKey($username) => self::MAX_PER_ACCOUNT] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max) || RateLimiter::hit($key, self::SECONDS) > $max) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        return null;
    }

    /**
     * After a successful login the computer starts anew. From the account only this attempt is taken back, otherwise
     * every login of the owner would give a fresh start to those who are guessing.
     */
    public static function succeeded(string $username): void
    {
        RateLimiter::clear(self::pairKey($username));
        RateLimiter::decrement(self::accountKey($username), self::SECONDS);
    }

    private static function pairKey(string $username): string
    {
        return 'login-pair:'.sha1(self::normalize($username).'|'.self::computer((string) request()->ip()));
    }

    private static function accountKey(string $username): string
    {
        return 'login-account:'.sha1(self::normalize($username));
    }

    private static function normalize(string $username): string
    {
        return Str::lower(trim($username));
    }

    /**
     * An IPv6 computer can choose any address within its /64 network, so that counts as one computer.
     */
    private static function computer(string $ip): string
    {
        return str_contains($ip, ':') ? (string) (Network::parse("{$ip}/64") ?? $ip) : $ip;
    }
}
