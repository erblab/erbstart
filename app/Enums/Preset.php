<?php

namespace App\Enums;

use App\StartPage\Theme;
use Filament\Support\Contracts\HasLabel;

/**
 * Ready-made sets of the colours that can be set. Choosing one only fills in the form; it is not stored anywhere, and
 * each colour can be changed afterwards.
 */
enum Preset: string implements HasLabel
{
    case Petrol = 'petrol';
    case Light = 'light';
    case Sky = 'sky';
    case Night = 'night';
    case Forest = 'forest';
    case Olive = 'olive';
    case Terracotta = 'terracotta';
    case Wine = 'wine';
    case Plum = 'plum';
    case Slate = 'slate';

    public function getLabel(): string
    {
        return match ($this) {
            self::Petrol => __('Petrol and dark grey'),
            self::Light => __('Light header'),
            self::Sky => __('Sky blue'),
            self::Night => __('Night blue'),
            self::Forest => __('Forest green'),
            self::Olive => __('Olive'),
            self::Terracotta => __('Terracotta'),
            self::Wine => __('Wine red'),
            self::Plum => __('Plum'),
            self::Slate => __('Slate grey'),
        };
    }

    /**
     * @return array<string, string|bool|null> by the fields of the settings
     */
    public function colours(): array
    {
        [$main, $header, $accent, $page, $hasGradient] = match ($this) {
            self::Petrol => [null, null, null, null, false],
            self::Light => [null, '#ffffff', null, '#eef1f3', false],
            self::Sky => ['#1b6ca8', '#1b6ca8', '#e08a1e', '#f1f6fa', true],
            self::Night => ['#2f4a7d', '#17233f', '#d09a2c', '#f2f4f8', true],
            self::Forest => ['#2f6b45', '#1d4a30', '#c98a1b', '#f2f6f2', true],
            self::Olive => ['#646b1e', '#3f4417', '#b5651d', '#f6f6ee', false],
            self::Terracotta => ['#a8452a', '#3b2a26', '#2f7f79', '#f8f4f1', false],
            self::Wine => ['#8c2342', '#5d1730', '#b98a2f', '#f8f4f5', true],
            self::Plum => ['#6b3f8c', '#43265c', '#c2792b', '#f6f4f9', true],
            self::Slate => ['#475569', '#1f2937', '#0e7490', '#f3f4f6', false],
        };

        return ['primary_color' => $main, 'header_color' => $header, 'accent_color' => $accent, 'page_color' => $page, 'header_gradient' => $hasGradient];
    }

    /**
     * The one whose colours these are, if there is any.
     *
     * @param  array<string, mixed>  $colours
     */
    public static function of(array $colours): ?self
    {
        // The colour of the program written out is the same as leaving the field empty.
        $usual = ['primary_color' => Theme::MAIN, 'header_color' => Theme::HEADER, 'page_color' => Theme::PAGE];
        $plain = fn (string $field): mixed => match (true) {
            $field === 'header_gradient' => (bool) ($colours[$field] ?? false),
            is_string($value = $colours[$field] ?? null) && $value !== '' && strtolower($value) !== ($usual[$field] ?? null) => strtolower($value),
            default => null,
        };

        return array_find(self::cases(), fn (self $preset): bool => array_all($preset->colours(), fn (mixed $value, string $field): bool => $value === $plain($field)));
    }
}
