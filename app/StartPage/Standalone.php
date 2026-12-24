<?php

namespace App\StartPage;

use App\Enums\Font;
use RuntimeException;

/**
 * What a page needs to be a single file: its styles, typeface, icons and script, all inside. It opens without the
 * internet and calls nothing.
 */
class Standalone
{
    /** Takes the place of the styles while the page is being made and checked, because they are big. */
    private const STYLES = '/* styles */';

    private const ICON_SHEET = 'fonts/bootstrap-icons/bootstrap-icons.min.css';

    private readonly string $styles;

    private readonly string $script;

    /** The part of the icons that every page needs: their typeface. */
    private readonly string $iconFace;

    /** @var array<string, string> the rule of each icon by its name */
    private readonly array $icons;

    public function __construct(Font $font)
    {
        $this->styles = self::withFiles(self::read("{$font->folder()}/faces.css"), $font->folder()).self::read('css/start.css');
        $this->script = self::read('js/start.js');
        $sheet = self::read(self::ICON_SHEET);
        $this->iconFace = self::withFiles((string) strstr($sheet, '.bi-', true), dirname(self::ICON_SHEET));
        preg_match_all('/\.bi-([a-z0-9-]+)::before\{[^}]*\}/', $sheet, $rules);
        $this->icons = array_combine($rules[1], $rules[0]);
    }

    /**
     * What the view needs.
     *
     * @return array{css: string, js: string, hash: string, icon: string, erb-on-light: string, erb-on-dark: string}
     */
    public function parts(): array
    {
        return [
            'css' => self::STYLES,
            'js' => $this->script,
            'hash' => 'sha256-'.base64_encode(hash('sha256', $this->script, true)),
            'icon' => self::address('favicon.ico'),
            'erb-on-light' => self::address('img/erb-on-light.svg'),
            'erb-on-dark' => self::address('img/erb-on-dark.svg'),
        ];
    }

    /**
     * Puts the styles into the page, with the rules of only those icons that are on it.
     */
    public function finish(string $html): string
    {
        [$head, $body] = explode('<body', $html, 2);
        preg_match_all('/\bbi-([a-z0-9-]+)/', $body, $used);

        return str_replace(self::STYLES, $this->styles.$this->iconFace.implode('', array_intersect_key($this->icons, array_flip($used[1]))), $head).'<body'.$body;
    }

    /**
     * Every file that the style sheet refers to, as a data address.
     */
    private static function withFiles(string $css, string $folder): string
    {
        return (string) preg_replace_callback('/url\("([^"?]+)[^"]*"\)/', fn (array $file): string => 'url("'.self::address("{$folder}/{$file[1]}").'")', $css);
    }

    private static function address(string $path): string
    {
        $type = match (pathinfo($path, PATHINFO_EXTENSION)) {
            'woff2' => 'font/woff2',
            'ico' => 'image/x-icon',
            'svg' => 'image/svg+xml',
            default => throw new RuntimeException("pages/file: {$path}"),
        };

        return "data:{$type};base64,".base64_encode(self::read($path));
    }

    private static function read(string $path): string
    {
        return @file_get_contents(public_path($path)) ?: throw new RuntimeException("pages/file: {$path}");
    }
}
