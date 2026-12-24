<?php

namespace App\Transfer;

use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\UnitContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * The content and the look as one JSON file: for moving them to another installation, or for keeping. There are no users,
 * no log and nothing of the trash in it. Loader reads it.
 */
class SavedFile
{
    public const PROGRAM = 'erbstart';

    /** Has to grow when a file of today could not be read any more. */
    public const FORMAT = 1;

    /** The parts of a file; each can be there without the other. */
    public const LOOK = 'look';

    public const CONTENT = 'content';

    /**
     * @param  list<string>  $parts
     */
    public static function make(array $parts): string
    {
        return json_encode([
            'program' => self::PROGRAM,
            'format' => self::FORMAT,
            'saved_at' => now()->toIso8601ZuluString(),
            ...(in_array(self::LOOK, $parts, true) ? [self::LOOK => self::look()] : []),
            ...(in_array(self::CONTENT, $parts, true) ? [self::CONTENT => self::content()] : []),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    }

    /**
     * @return array<string, mixed>
     */
    private static function look(): array
    {
        $setting = Setting::current();

        return Arr::only($setting->attributesToArray(), array_keys($setting->rules()));
    }

    /**
     * Everything in its order. References are the address parts of the units, because ids differ everywhere.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private static function content(): array
    {
        return [
            'units' => self::ordered(Unit::query())
                ->map(fn (Unit $unit): array => self::fields($unit) + ['networks' => $unit->networks()->orderBy('id')->pluck('cidr')->all()])->all(),
            'messages' => Message::query()->orderBy('id')->get()->map(self::item(...))->all(),
            'quick_links' => self::ordered(QuickLink::query())->map(self::item(...))->all(),
            'categories' => self::ordered(Category::query())->map(fn (Category $category): array => self::fields($category) + [
                'links' => self::ordered($category->links()->getQuery())->map(fn (Link $link): array => self::item($link) + [
                    'badges' => self::ordered($link->badges()->getQuery())->map(self::item(...))->all(),
                ])->all(),
            ])->all(),
            'footer_links' => self::ordered(FooterLink::query())->map(self::item(...))->all(),
        ];
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return Collection<int, T>
     */
    private static function ordered(Builder $query): Collection
    {
        return $query->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * With the units it belongs to. A link can have an address and a note of its own in each.
     *
     * @return array<string, mixed>
     */
    private static function item(UnitContent $item): array
    {
        $units = $item->units()->orderBy('units.sort_order')->orderBy('units.id')->get();

        return Arr::except(self::fields($item), ['category_id', 'link_id']) + ['units' => $units->map(fn (Unit $unit): array|string => $item instanceof Link
            ? ['unit' => $unit->slug, 'url' => $unit->getRelation('pivot')->url, 'note' => $unit->getRelation('pivot')->note]
            : $unit->slug)->all()];
    }

    /**
     * @return array<string, mixed>
     */
    private static function fields(Unit|Category|UnitContent $record): array
    {
        return Arr::only($record->attributesToArray(), array_keys($record->rules()));
    }
}
