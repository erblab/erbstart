<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A logo as a data address: PNG, JPG or WebP. What counts is the content itself, not the name of the file or what the
 * browser says about it. There is no SVG on purpose, because that can hold a script.
 */
class Picture implements ValidationRule
{
    /** The picture is inside every page, so it has to stay small. */
    public const MAX_KILOBYTES = 256;

    public const MAX_PIXELS = 4000;

    private const TYPES = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_WEBP => 'image/webp'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $content = is_string($value) ? self::content($value) : null;

        match (true) {
            $content !== null && strlen($content) > self::MAX_KILOBYTES * 1024 => $fail(__('The logo can be at most :size KB.', ['size' => self::MAX_KILOBYTES])),
            // Only one spelling of the same picture, so the page can take it over as it is.
            $content === null || self::type($content) === null || self::address($content) !== $value => $fail(__('The logo has to be a whole PNG, JPG or WebP picture, at most :pixels pixels wide and high.', ['pixels' => self::MAX_PIXELS])),
            default => null,
        };
    }

    /**
     * The content of a file as a data address. If it is not a picture, the rule above will refuse it.
     */
    public static function address(string $content): string
    {
        return 'data:'.(self::type($content) ?? 'unknown').';base64,'.base64_encode($content);
    }

    /**
     * What the log shows of it, for example "PNG, 320 × 80, 1a2b3c4d". The last part changes with the content.
     */
    public static function describe(string $address): string
    {
        [$width, $height] = @getimagesizefromstring((string) self::content($address)) ?: [0, 0];

        return strtoupper((string) preg_replace('~^data:image/|;.*$~s', '', $address)).", {$width} × {$height}, ".substr(md5($address), 0, 8);
    }

    private static function content(string $address): ?string
    {
        return preg_match('~^data:[a-z/]+;base64,~', $address, $start) ? (base64_decode(substr($address, strlen($start[0])), true) ?: null) : null;
    }

    /**
     * Whole pictures only: whatever is cut off, or has something else after its end, is refused.
     */
    private static function type(string $content): ?string
    {
        [$width, $height, $type] = @getimagesizefromstring($content) ?: [0, 0, 0];

        $isWhole = match ($type) {
            IMAGETYPE_PNG => self::pngLength($content) === strlen($content),
            IMAGETYPE_JPEG => str_ends_with($content, "\xFF\xD9"),
            IMAGETYPE_WEBP => (unpack('V', $content, 4)[1] ?? 0) + 8 === strlen($content),
            default => false,
        };

        return $isWhole && min($width, $height) > 0 && max($width, $height) <= self::MAX_PIXELS ? self::TYPES[$type] : null;
    }

    /**
     * A PNG is a row of blocks, each with its length, name, content and checksum. The one named IEND is the last.
     */
    private static function pngLength(string $content): ?int
    {
        for ($place = 8; $place + 12 <= strlen($content); $place += $size + 12) {
            $size = unpack('N', $content, $place)[1];
            $block = substr($content, $place + 4, $size + 4);

            if (strlen($block) !== $size + 4 || substr($content, $place + 8 + $size, 4) !== hash('crc32b', $block, true)) {
                return null;
            }

            if (str_starts_with($block, 'IEND')) {
                return $place + $size + 12;
            }
        }

        return null;
    }
}
