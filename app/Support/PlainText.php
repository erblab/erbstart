<?php

namespace App\Support;

use Normalizer;

/**
 * Text as a search compares it: without accents and capitals. public/js/start.js does the same on the start page.
 */
class PlainText
{
    public static function of(string $text): string
    {
        return mb_strtolower((string) preg_replace('/\p{M}/u', '', (string) Normalizer::normalize($text, Normalizer::FORM_D)));
    }

    /**
     * Whether every word of the search is in one of the texts.
     *
     * @param  list<?string>  $texts
     */
    public static function matches(array $texts, string $search): bool
    {
        $text = self::of(implode("\n", array_filter($texts)));

        return array_all(preg_split('/\s+/', self::of($search), flags: PREG_SPLIT_NO_EMPTY) ?: [], fn (string $word): bool => str_contains($text, $word));
    }
}
