<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Model;

/**
 * Choosing a Bootstrap icon by its English name, with its picture.
 */
class IconSelect
{
    private const SHEET = 'fonts/bootstrap-icons/bootstrap-icons.min.css';

    /**
     * @param  class-string<Model>  $model
     */
    public static function make(string $model): Select
    {
        return ModelField::of(Select::make('icon'), $model)
            ->searchable()
            ->allowHtml()
            ->options(fn (): array => self::labels(['link-45deg', 'house', 'envelope', 'telephone', 'calendar3', 'people', 'person-badge', 'file-earmark-text', 'folder', 'gear', 'wrench-adjustable', 'printer', 'pc-display', 'hospital', 'heart-pulse', 'book', 'clock', 'cart', 'shield-lock', 'question-circle']))
            ->getSearchResultsUsing(fn (string $search): array => self::labels(array_slice(array_values(array_filter(self::names(), fn (string $name): bool => str_contains($name, str_replace(' ', '-', mb_strtolower(trim($search)))))), 0, 60)))
            ->getOptionLabelUsing(fn (?string $value): ?string => $value === null ? null : self::label($value))
            ->helperText(__('Search in English, for example phone, calendar or printer.'));
    }

    public static function label(string $name): string
    {
        return '<i class="bi bi-'.e($name).'" aria-hidden="true"></i> '.e($name);
    }

    /**
     * @param  list<string>  $names
     * @return array<string, string>
     */
    private static function labels(array $names): array
    {
        return array_combine($names, array_map(self::label(...), $names));
    }

    /**
     * @return list<string>
     */
    private static function names(): array
    {
        preg_match_all('/\.bi-([a-z0-9-]+)::?before/', (string) file_get_contents(public_path(self::SHEET)), $found);

        return $found[1];
    }
}
