<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * The settings of an installation. Its key is made here, on the spot: no package has one in it.
 */
class SettingsFile
{
    /**
     * @return bool whether it has just been made; one that is there already is never touched
     */
    public static function make(string $file): bool
    {
        if (file_exists($file)) {
            return false;
        }

        $key = 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')));
        $content = str_replace('APP_KEY=', "APP_KEY={$key}", (string) file_get_contents(base_path('settings.example.env')), $count);
        // Under another name first, so that a full disk cannot leave half of it behind.
        $mask = umask(0077);
        $isWritten = $count === 1 && @file_put_contents("{$file}.new", $content) === strlen($content) && @rename("{$file}.new", $file);
        umask($mask);

        return $isWritten ?: throw new RuntimeException("settings/write: {$file}");
    }
}
