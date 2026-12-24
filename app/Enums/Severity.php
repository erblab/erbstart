<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Severity: string implements HasLabel
{
    case Info = 'info';
    case Warning = 'warning';
    case Critical = 'critical';

    public function getLabel(): string
    {
        return match ($this) {
            self::Info => __('Information'),
            self::Warning => __('Warning'),
            self::Critical => __('Critical'),
        };
    }

    /** The heavier one comes first on the start page. */
    public function weight(): int
    {
        return match ($this) {
            self::Info => 1,
            self::Warning => 2,
            self::Critical => 3,
        };
    }

    /** Name of a Bootstrap icon. */
    public function icon(): string
    {
        return match ($this) {
            self::Info => 'info-circle-fill',
            self::Warning => 'exclamation-triangle-fill',
            self::Critical => 'exclamation-octagon-fill',
        };
    }
}
