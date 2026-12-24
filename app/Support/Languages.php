<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Locale;

/**
 * The languages of the program: one for every JSON file in the lang folder of the program or of the installation,
 * nothing else to register.
 */
class Languages
{
    /**
     * Only files that can be used. One spoiled by a missing comma is left out, so it cannot stop the program.
     *
     * @return list<string>
     */
    public static function available(): array
    {
        $languages = [];

        foreach ([lang_path(), config('erbstart.languages')] as $folder) {
            foreach (glob("{$folder}/*.json") ?: [] as $file) {
                // A spoiled file of the installation, the later one, takes out the program's own of the same name too: the
                // framework reads both.
                $languages[basename($file, '.json')] = json_validate((string) @file_get_contents($file));
            }
        }

        ksort($languages);

        return array_values(array_filter(
            array_keys(array_filter($languages)),
            fn (string $language): bool => preg_match('/^[a-z]{2,3}(_[A-Za-z]{2,4})?$/D', $language) === 1,
        ));
    }

    /**
     * @return array<string, string> the name of each in its own language, for example "de" => "Deutsch"
     */
    public static function names(): array
    {
        return array_map(fn (string $language): string => mb_convert_case((string) Locale::getDisplayName($language, $language), MB_CASE_TITLE), array_combine(self::available(), self::available()));
    }

    /**
     * The rule of a field that holds a language. What is there already may stay even if its file has gone since, so that
     * the rest of the record can still be saved.
     *
     * @return list<mixed>
     */
    public static function rule(?string $present): array
    {
        return ['nullable', Rule::in(array_filter([...self::available(), $present]))];
    }

    /**
     * The language of the start page: the one set at the look, or if there is none or its file has gone, that of the
     * installation.
     */
    public static function ofPage(?string $chosen): string
    {
        return in_array($chosen, self::available(), true) ? $chosen : self::ofInstallation();
    }

    /**
     * The language of the installation. The framework overwrites its own setting with that of the user.
     * If there is no usable file of it, English.
     */
    public static function ofInstallation(): string
    {
        return in_array(config('erbstart.locale'), self::available(), true) ? config('erbstart.locale') : 'en';
    }
}
