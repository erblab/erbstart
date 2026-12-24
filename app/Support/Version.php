<?php

namespace App\Support;

/**
 * The version of the program, from the file VERSION.
 */
class Version
{
    public static function current(): string
    {
        return self::in(base_path());
    }

    /**
     * What runs from the repository can be ahead of the version whose number it has.
     */
    public static function in(string $root): string
    {
        return trim((string) @file_get_contents("{$root}/VERSION")).(file_exists("{$root}/.git") ? '-dev' : '');
    }
}
