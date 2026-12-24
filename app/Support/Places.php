<?php

namespace App\Support;

/**
 * Where the things live that belong to an installation and not to the program: all of them in one folder outside the
 * program, so that a new version can take the place of the old one without touching any of them.
 *
 * Works without the framework, because the start page has to find its files without it.
 */
class Places
{
    public const DATA = '/var/lib/erbstart';

    /**
     * The folder of the database, the ready-made pages, the backups, the settings and the installation's own languages.
     */
    public static function data(): string
    {
        return self::variable('ERBSTART_DATA') ?? self::DATA;
    }

    public static function pages(): string
    {
        return self::variable('ERBSTART_PAGES') ?? self::data().'/pages';
    }

    /**
     * The settings file: ".env" next to the program if it runs from its source, otherwise in the folder of the data.
     */
    public static function settings(string $root): string
    {
        return is_file("{$root}/.env") ? "{$root}/.env" : self::data().'/settings.env';
    }

    /**
     * A real variable of the environment; an empty one counts as missing.
     */
    private static function variable(string $name): ?string
    {
        return ($_SERVER[$name] ?? null) ?: (getenv($name) ?: null);
    }
}
