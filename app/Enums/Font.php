<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The typefaces of the start page. The value is the folder in public/fonts, with the files, the licence and the style
 * sheet "faces.css". Each has the letters of Hungarian and of the other languages with Latin letters.
 */
enum Font: string implements HasLabel
{
    case Barlow = 'barlow';
    case Inter = 'inter';
    case OpenSans = 'open-sans';
    case SourceSans = 'source-sans-3';
    case IbmPlexSans = 'ibm-plex-sans';
    case Nunito = 'nunito';
    case Atkinson = 'atkinson-hyperlegible-next';
    case SourceSerif = 'source-serif-4';

    public function getLabel(): string
    {
        return match ($this) {
            self::Barlow, self::Inter, self::Nunito => $this->name,
            self::OpenSans => 'Open Sans',
            self::SourceSans => 'Source Sans',
            self::IbmPlexSans => 'IBM Plex Sans',
            self::Atkinson => 'Atkinson Hyperlegible',
            self::SourceSerif => 'Source Serif',
        };
    }

    /**
     * What it is like, for who chooses.
     */
    public function hint(): string
    {
        return match ($this) {
            self::Barlow => __('narrow, the one of the program'),
            self::Inter => __('neutral, clear on screens'),
            self::OpenSans => __('neutral, friendly'),
            self::SourceSans => __('light, airy'),
            self::IbmPlexSans => __('technical'),
            self::Nunito => __('rounded'),
            self::Atkinson => __('for weaker eyesight'),
            self::SourceSerif => __('with serifs, like a book'),
        };
    }

    public function folder(): string
    {
        return "fonts/{$this->value}";
    }
}
