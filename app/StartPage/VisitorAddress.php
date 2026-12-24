<?php

namespace App\StartPage;

use App\Support\Network;

/**
 * The address of the visitor's computer. Works without the framework, and gives the same answer as the framework.
 */
class VisitorAddress
{
    /**
     * Behind a proxy the direct caller is the proxy itself, and the visitor is in the forwarded list. Anyone can write
     * into that list, so it is read from its end, and only as far as listed proxies vouch for it.
     *
     * @param  array<string, mixed>  $server  $_SERVER
     * @param  ?string  $proxies  TRUSTED_PROXIES: addresses and networks separated by commas, or * for any direct caller
     */
    public static function of(array $server, ?string $proxies): string
    {
        $visitor = (string) ($server['REMOTE_ADDR'] ?? '');
        $trusted = self::networks($proxies, $visitor);
        $forwarded = $server['HTTP_X_FORWARDED_FOR'] ?? '';

        foreach (array_reverse(explode(',', is_string($forwarded) ? $forwarded : '')) as $step) {
            if (! self::isIn($trusted, $visitor)) {
                break;
            }

            $step = self::withoutPort(trim($step));

            if ($step === '') {
                continue;
            }

            // A step that cannot be read hides whoever was before it.
            if (filter_var($step, FILTER_VALIDATE_IP) === false) {
                break;
            }

            $visitor = $step;
        }

        return $visitor;
    }

    /**
     * Whether the direct caller is a listed proxy, so that what it forwards can be believed.
     *
     * @param  array<string, mixed>  $server
     */
    public static function comesThroughProxy(array $server, ?string $proxies): bool
    {
        $caller = (string) ($server['REMOTE_ADDR'] ?? '');

        return self::isIn(self::networks($proxies, $caller), $caller);
    }

    /**
     * @return list<Network>
     */
    private static function networks(?string $proxies, string $caller): array
    {
        $list = in_array($proxies, ['*', '**'], true) ? $caller : (string) $proxies;

        return array_values(array_filter(array_map(Network::parse(...), explode(',', $list))));
    }

    /**
     * @param  list<Network>  $networks
     */
    private static function isIn(array $networks, string $address): bool
    {
        return array_any($networks, fn (Network $network): bool => $network->contains($address));
    }

    /**
     * Some proxies add the port: 192.0.2.1:5120 or [2001:db8::1]:5120.
     */
    private static function withoutPort(string $step): string
    {
        return preg_match('/^\[([^\]]+)\]|^([\d.]+):\d+$/', $step, $match) ? ($match[2] ?? $match[1]) : $step;
    }
}
