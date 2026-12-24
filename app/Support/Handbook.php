<?php

namespace App\Support;

use Dom\HTMLDocument;
use Illuminate\Support\Str;

/**
 * A handbook of the docs folder as HTML, so that the screens and the repository have the same text. A language without
 * handbooks gets the English ones.
 */
class Handbook
{
    public const BOOKS = ['editor', 'admin', 'installation'];

    private readonly HTMLDocument $document;

    public function __construct(string $book)
    {
        $folder = self::folder(self::language());
        $this->document = HTMLDocument::createFromString('<!DOCTYPE html><body>'.Str::markdown((string) file_get_contents("{$folder}/{$book}.md"), ['html_input' => 'escape', 'allow_unsafe_links' => false]), LIBXML_NOERROR);

        foreach ($this->document->querySelectorAll('h1, h2, h3') as $heading) {
            $heading->setAttribute('id', self::anchor($heading->textContent));
        }

        foreach ($this->document->querySelectorAll('img') as $picture) {
            $name = basename($picture->getAttribute('src'));
            $picture->setAttribute('src', route('filament.admin.handbook-picture', [self::language(), $name, 'v' => substr((string) md5_file("{$folder}/pictures/{$name}"), 0, 8)], absolute: false));
            $picture->setAttribute('loading', 'lazy');
        }

        foreach ($this->document->querySelectorAll('a') as $link) {
            $address = $link->getAttribute('href');

            if (preg_match('/^https?:/', $address)) {
                $link->setAttribute('target', '_blank');
                $link->setAttribute('rel', 'noopener');
            } elseif (preg_match('/^('.implode('|', self::BOOKS).')\.md(#.+)?$/D', $address, $match)) {
                $link->setAttribute('href', "?book={$match[1]}".($match[2] ?? ''));
            } elseif (! str_starts_with($address, '#')) {
                // Another file of the repository, which cannot be opened from here.
                $link->replaceWith(...$link->childNodes);
            }
        }
    }

    public static function language(): string
    {
        return is_file(self::folder(app()->getLocale()).'/editor.md') ? app()->getLocale() : 'en';
    }

    /**
     * A picture of the handbooks, or null if there is no such picture.
     */
    public static function picture(string $language, string $name): ?string
    {
        $file = self::folder($language)."/pictures/{$name}";

        return preg_match('/^[a-zA-Z_]+$/D', $language) && preg_match('/^[a-z0-9-]+\.png$/D', $name) && is_file($file) ? $file : null;
    }

    public function html(): string
    {
        return $this->document->body->innerHTML;
    }

    public function title(): string
    {
        return $this->document->querySelector('h1')->textContent ?? '';
    }

    /**
     * @return array<string, string> the main parts: title by anchor
     */
    public function contents(): array
    {
        $contents = [];

        foreach ($this->document->querySelectorAll('h2') as $heading) {
            $contents[(string) $heading->getAttribute('id')] = $heading->textContent;
        }

        return $contents;
    }

    /**
     * The way GitHub makes them of the headings, because the references in the files are made for that.
     */
    private static function anchor(string $heading): string
    {
        return str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N} _-]/u', '', mb_strtolower($heading)));
    }

    private static function folder(string $language): string
    {
        return base_path("docs/{$language}");
    }
}
