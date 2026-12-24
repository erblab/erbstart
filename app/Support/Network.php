<?php

namespace App\Support;

/**
 * An IPv4 or IPv6 network in CIDR form, always spelled the same way: 192.0.2.77/24 becomes 192.0.2.0/24.
 *
 * The start page uses it without the framework, so it must not depend on any package.
 */
final readonly class Network
{
    private function __construct(public string $address, public int $prefix) {}

    /**
     * A single address counts as a network of one computer.
     */
    public static function parse(string $value): ?self
    {
        if (! preg_match('~^([0-9a-fA-F.:]+)(?:/(\d{1,3}))?$~D', trim($value), $match) || ($bytes = @inet_pton($match[1])) === false) {
            return null;
        }

        $bits = strlen($bytes) * 8;
        $prefix = (int) ($match[2] ?? $bits);

        if ($prefix > $bits) {
            return null;
        }

        // An IPv4 address written as IPv6 (::ffff:192.0.2.0) is the same as the IPv4 one.
        if ($bits === 128 && $prefix >= 96 && str_starts_with($bytes, "\0\0\0\0\0\0\0\0\0\0\xff\xff")) {
            $bytes = substr($bytes, 12);
            $bits = 32;
            $prefix -= 96;
        }

        $mask = str_pad(str_repeat("\xff", intdiv($prefix, 8)).($prefix % 8 ? chr(0xFF << (8 - $prefix % 8) & 0xFF) : ''), intdiv($bits, 8), "\0");

        return new self((string) inet_ntop($bytes & $mask), $prefix);
    }

    public function contains(string $address): bool
    {
        $single = self::parse($address);

        // Cut to the length of this network, the address has to give this very network.
        return $single !== null
            && self::parse("{$single->address}/{$this->prefix}")?->address === $this->address;
    }

    public function __toString(): string
    {
        return "{$this->address}/{$this->prefix}";
    }
}
