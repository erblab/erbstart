<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ColorScheme: string implements HasLabel
{
    case System = 'system';
    case Light = 'light';
    case Dark = 'dark';

    public function getLabel(): string
    {
        return match ($this) {
            self::System => __('Follow the computer'),
            self::Light => __('Light'),
            self::Dark => __('Dark'),
        };
    }
}
