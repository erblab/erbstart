<?php

namespace App\StartPage;

use App\Enums\ColorScheme;
use App\Models\Setting;
use App\Support\Colour;

/**
 * Every colour of the start page, in light and in dark, reckoned from the four that can be set. The colour of a text can
 * never be set: it follows from what is behind it, so it can always be read.
 */
final readonly class Theme
{
    public const MAIN = '#0e7490';

    public const HEADER = '#2b2d31';

    public const PAGE = '#f4f5f6';

    /** The links in dark, as long as the main colour is the one above. */
    private const MAIN_ON_DARK = '#4db8d4';

    private Colour $main;

    private Colour $header;

    private Colour $accent;

    private Colour $page;

    public function __construct(?string $main = null, ?string $header = null, ?string $accent = null, ?string $page = null, private bool $hasGradient = false)
    {
        $this->main = Colour::of($main ?: self::MAIN);
        $this->header = Colour::of($header ?: self::HEADER);
        $this->accent = Colour::of($accent ?: (string) $this->main);
        $this->page = Colour::of($page ?: self::PAGE);
    }

    public static function of(Setting $setting): self
    {
        return new self($setting->primary_color, $setting->header_color, $setting->accent_color, $setting->page_color, $setting->header_gradient);
    }

    /**
     * The style of the page. Following the computer needs both sets, and the visitor's own choice is stronger. On paper
     * it is always the light one, because browsers do not print the backgrounds.
     */
    public function css(ColorScheme $scheme): string
    {
        [$light, $dark] = [self::declarations(['color-scheme' => 'light'] + $this->light()), self::declarations(['color-scheme' => 'dark'] + $this->dark())];

        return ":root{{$light}}".match ($scheme) {
            ColorScheme::Light => '',
            ColorScheme::Dark => "@media screen{:root{{$dark}}}",
            ColorScheme::System => "@media screen{@media(prefers-color-scheme:dark){:root:not([data-mode=light]){{$dark}}}:root[data-mode=dark]{{$dark}}}",
        };
    }

    /**
     * @return array<string, string|Colour>
     */
    public function light(): array
    {
        $card = Colour::of('#ffffff');
        $tint = $card->mix($this->accent, .08);
        $info = $card->mix($this->main, .08);

        return [
            '--page' => $this->page,
            '--page-ink' => $this->page->ink(),
            '--card' => $card,
            '--ink' => '#111111',
            '--muted' => Colour::of('#5b626b')->visibleOn([$card, $tint], Colour::TEXT),
            '--line' => '#dfe3e6',
            '--edge' => '#c3cad0',
            '--main' => $this->main,
            '--main-ink' => $this->main->ink(),
            '--link' => $this->main->visibleOn([$card, $tint, $info], Colour::TEXT),
            '--accent' => $this->accent,
            '--accent-ink' => $this->accent->ink(),
            '--tint' => $tint,
            '--info' => $info,
            '--warning' => '#fff3e2',
            '--warning-line' => '#d9822b',
            '--warning-sign' => '#a85a0b',
            '--critical' => '#fdeaea',
            '--critical-line' => '#c0282d',
            '--critical-sign' => '#c0282d',
            '--plate' => 'transparent',
            '--on-light' => 'inline',
            '--on-dark' => 'none',
        ] + $this->headerColours($this->header);
    }

    /**
     * @return array<string, string|Colour>
     */
    public function dark(): array
    {
        $isOwnPage = (string) $this->page === self::PAGE;
        $page = $isOwnPage ? Colour::of('#2b2d31') : $this->page->withLightness(.18, .25);
        $card = $isOwnPage ? Colour::of('#34373c') : $this->page->withLightness(.225, .25);
        // Only as much lighter as it takes to stand out from the card.
        $main = $this->main->visibleOn([$card], 1.3);
        $accent = $this->accent->visibleOn([$card], 3);
        $tint = $card->mix($accent, .1);
        $info = $card->mix($main, .16);
        $hasDarkHeader = (string) $this->header->ink() === '#ffffff';
        $header = match (true) {
            (string) $this->header === self::HEADER => Colour::of('#1f2124'),
            $hasDarkHeader => $this->header->mix(Colour::of('#000000'), .3),
            default => $this->header->withLightness(.14, .35),
        };

        return [
            '--page' => $page,
            '--page-ink' => '#f1f2f3',
            '--card' => $card,
            '--ink' => '#f1f2f3',
            '--muted' => Colour::of('#b3b9c0')->visibleOn([$card, $tint], Colour::TEXT),
            '--line' => '#484c53',
            '--edge' => '#6a7078',
            '--main' => $main,
            '--main-ink' => $main->ink(),
            '--link' => ((string) $this->main === self::MAIN ? Colour::of(self::MAIN_ON_DARK) : $this->main)->visibleOn([$card, $tint, $info], Colour::TEXT),
            '--accent' => $accent,
            '--accent-ink' => $accent->ink(),
            '--tint' => $tint,
            '--info' => $info,
            '--warning' => '#45392a',
            '--warning-line' => '#d9822b',
            '--warning-sign' => '#f0a95a',
            '--critical' => '#4a2f31',
            '--critical-line' => '#d9666a',
            '--critical-sign' => '#f39a9d',
            // A logo made for a light header would be lost on a dark one, so it keeps the light one behind it.
            '--plate' => $hasDarkHeader ? 'transparent' : (string) $this->header,
            '--on-light' => 'none',
            '--on-dark' => 'inline',
        ] + $this->headerColours($header);
    }

    /**
     * What is worth telling to who sets the colours.
     *
     * @return list<string>
     */
    public function notes(): array
    {
        $white = Colour::of('#ffffff');
        $notes = [];

        if ($this->main->contrast($white) < Colour::TEXT) {
            $notes[] = __('Links in the main colour would be hard to read on the white cards, so they get a darker shade of it: :colour.', ['colour' => $this->light()['--link']]);
        }

        if ($this->accent->contrast($white) < 1.5) {
            $notes[] = __('The highlight colour can hardly be seen on the white cards.');
        }

        return $notes;
    }

    /**
     * @return array<string, string|Colour>
     */
    private function headerColours(Colour $header): array
    {
        $ink = $header->ink();
        // Always away from the letters, so the transition makes them only easier to read.
        $away = Colour::of((string) $ink === '#ffffff' ? '#000000' : '#ffffff');
        $box = $header->mix($ink, .14);
        $box = $box->contrast($ink) >= Colour::TEXT ? $box : $header->mix($away, .14);
        $hint = $ink->mix($box, .15);
        $isOwn = (string) $this->header === self::HEADER;

        return [
            '--head' => $header,
            '--head-end' => $this->hasGradient ? $header->mix($away, .25) : $header,
            '--head-ink' => $ink,
            '--head-line' => $header->mix($ink, .45),
            '--head-box' => $box,
            '--head-hint' => $hint->contrast($box) >= Colour::TEXT ? $hint : $ink,
            // The block of the word mark is petrol or has the colour of the letters, never any other.
            '--block' => $isOwn ? self::MAIN : $ink,
            '--block-letter' => $isOwn ? '#ffffff' : 'transparent',
        ];
    }

    /**
     * @param  array<string, string|Colour>  $values
     */
    private static function declarations(array $values): string
    {
        return implode(';', array_map(fn (string $name, string|Colour $value): string => "{$name}:{$value}", array_keys($values), $values));
    }
}
