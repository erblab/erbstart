<?php

namespace App\Support;

/**
 * A colour, and how well it can be read on another one. The numbers are the contrast ratios of WCAG 2: 4.5 is enough for
 * ordinary text, 3 for a line or a sign.
 */
final readonly class Colour
{
    public const TEXT = 4.5;

    private function __construct(private int $red, private int $green, private int $blue) {}

    public static function of(string $hex): self
    {
        return new self(...array_map(hexdec(...), str_split(substr($hex, 1), 2)));
    }

    public function __toString(): string
    {
        return sprintf('#%02x%02x%02x', $this->red, $this->green, $this->blue);
    }

    public function contrast(self $other): float
    {
        $lights = [$this->luminance() + .05, $other->luminance() + .05];

        return max($lights) / min($lights);
    }

    public function mix(self $other, float $share): self
    {
        $between = fn (int $mine, int $its): int => (int) round($mine + ($its - $mine) * $share);

        return new self($between($this->red, $other->red), $between($this->green, $other->green), $between($this->blue, $other->blue));
    }

    /**
     * The colour of the letters on this one: white if it can be read, otherwise a black.
     */
    public function ink(): self
    {
        foreach (['#ffffff', '#111111'] as $ink) {
            if ($this->contrast(self::of($ink)) >= self::TEXT) {
                return self::of($ink);
            }
        }

        // Where white is just not enough, black always is.
        return self::of('#000000');
    }

    /**
     * The same colour, only as much lighter or darker as it takes to have the contrast on every background.
     *
     * @param  list<self>  $backgrounds
     */
    public function visibleOn(array $backgrounds, float $contrast): self
    {
        $isDark = array_sum(array_map(fn (self $background): float => $background->luminance(), $backgrounds)) / count($backgrounds) < .18;
        [, , $lightness] = $this->hsl();
        $colour = $this;

        while (! array_all($backgrounds, fn (self $background): bool => $colour->contrast($background) >= $contrast) && ($isDark ? $lightness < 1 : $lightness > 0)) {
            $lightness = min(1, max(0, $lightness + ($isDark ? .01 : -.01)));
            // On dark a lighter shade would be glaring if it stayed as vivid.
            $colour = $this->withLightness($lightness, $isDark ? .75 : 1);
        }

        return $colour;
    }

    /**
     * The same hue at another lightness (0–1), and not more vivid than the limit.
     */
    public function withLightness(float $lightness, float $saturation = 1): self
    {
        [$hue, $own] = $this->hsl();
        $reach = min($own, $saturation) * min($lightness, 1 - $lightness);
        $channel = function (int $offset) use ($hue, $lightness, $reach): int {
            $place = fmod($offset + $hue * 12, 12);

            return (int) round(255 * ($lightness - $reach * max(-1, min($place - 3, 9 - $place, 1))));
        };

        return new self($channel(0), $channel(8), $channel(4));
    }

    /**
     * @return array{float, float, float} hue, saturation and lightness, each 0–1
     */
    private function hsl(): array
    {
        [$red, $green, $blue] = [$this->red / 255, $this->green / 255, $this->blue / 255];
        [$most, $least] = [max($red, $green, $blue), min($red, $green, $blue)];
        [$lightness, $range] = [($most + $least) / 2, $most - $least];

        if ($range == 0) {
            return [0, 0, $lightness];
        }

        $hue = match ($most) {
            $red => fmod(($green - $blue) / $range + 6, 6),
            $green => ($blue - $red) / $range + 2,
            default => ($red - $green) / $range + 4,
        };

        return [$hue / 6, $range / (1 - abs(2 * $lightness - 1)), $lightness];
    }

    private function luminance(): float
    {
        $linear = fn (int $channel): float => ($share = $channel / 255) <= .04045 ? $share / 12.92 : (($share + .055) / 1.055) ** 2.4;

        return .2126 * $linear($this->red) + .7152 * $linear($this->green) + .0722 * $linear($this->blue);
    }
}
