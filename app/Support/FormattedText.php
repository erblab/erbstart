<?php

namespace App\Support;

use App\Rules\WebAddress;
use Closure;
use Illuminate\Support\HtmlString;

/**
 * A text that can have **bold**, *italic* and [links](https://example.com), the way the buttons of the editor write them.
 * There is nothing else on purpose: everything apart from these three stays the text that was typed, HTML too.
 */
class FormattedText
{
    private const LINK = '\[(?<text>[^\[\]\n]+)\]\((?<address>(?:[^()\s]|\([^()\s]*\))++)\)';

    private const MARKS = '/'.self::LINK.'|\*\*(?=[^\s*])(?<bold>.+?)(?<=[^\s*])\*\*|\*(?=[^\s*])(?<italic>.+?)(?<=[^\s*])\*/u';

    /**
     * @param  Closure(string): mixed  $target  the attributes of a link to the given address
     */
    public static function html(string $text, Closure $target): HtmlString
    {
        $html = '';
        $from = 0;
        preg_match_all(self::MARKS, $text, $marks, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        foreach ($marks as $mark) {
            [$whole, $place] = $mark[0];
            $address = (string) $mark['address'][0];
            $inside = self::html((string) ($mark['text'][0] ?? $mark['bold'][0] ?? $mark['italic'][0]), $target);
            $html .= e(substr($text, $from, $place - $from)).match (true) {
                $mark['bold'][0] !== null => "<strong>{$inside}</strong>",
                $mark['italic'][0] !== null => "<em>{$inside}</em>",
                WebAddress::isValid($address) => trim('<a href="'.e($address).'" '.$target($address)).">{$inside}</a>",
                default => $inside,
            };
            $from = $place + strlen((string) $whole);
        }

        return new HtmlString($html.e(substr($text, $from)));
    }

    /**
     * @return list<string> the addresses of the links in the text
     */
    public static function addresses(string $text): array
    {
        preg_match_all('/'.self::LINK.'/u', $text, $links);

        return $links['address'];
    }
}
