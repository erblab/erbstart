<?php

namespace App\Filament\Support;

use App\Models\Unit;
use App\Models\UnitContent;
use App\Support\Labels;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Editing content that is shared by every unit or belongs to certain units.
 */
abstract class ContentResource extends EditorResource
{
    /**
     * The units the user may put content into. Without a second one there is nothing to choose.
     *
     * @return Collection<int, Unit>
     */
    public static function units(): Collection
    {
        $user = auth()->user();

        return Unit::query()->when(! $user->isAdmin(), fn (Builder $query) => $query->whereKey($user->unitIds()))->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * An editor's list has what the visitors of the own units see.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['assignments', 'units']);
        $user = auth()->user();

        // @phpstan-ignore method.notFound (a scope of UnitContent)
        return $user === null || $user->isAdmin() ? $query : $query->visibleInAny($user->unitIds());
    }

    public static function onlyOrderable(Builder $query): Builder
    {
        $user = auth()->user();

        // @phpstan-ignore method.notFound (a scope of UnitContent)
        return $user->isAdmin() ? $query : $query->ownedBy($user);
    }

    /**
     * @param  UnitContent  $record
     */
    public static function state(Model $record): array
    {
        $units = array_intersect(static::units()->modelKeys(), $record->assignments()->pluck('unit_id')->all());

        return parent::state($record) + ['units' => array_values(array_map(strval(...), $units))];
    }

    /**
     * @param  UnitContent  $record
     */
    public static function save(Model $record, array $data): Model
    {
        parent::save($record, $data);
        static::saveUnits($record, $data['units'] ?? [], $data['own'] ?? []);

        return $record;
    }

    /**
     * Who sees the item, and what is different there. Only the units offered on the form are touched: one in the trash,
     * or one that the editor has nothing to do with, stays as it is.
     *
     * @param  array<array-key, mixed>  $chosen  ids of units
     * @param  array<array-key, array<string, mixed>>  $values  the unit's own values by its id, if the content has any
     */
    protected static function saveUnits(UnitContent $record, array $chosen, array $values = []): void
    {
        $rows = $record->assignments()->get()->keyBy('unit_id');
        $removed = [];

        foreach (static::units()->modelKeys() as $unit) {
            $own = array_map(fn (mixed $value): mixed => blank($value) ? null : $value, $values[$unit] ?? []);
            // On a shared item the row does not tell who sees it, so it only has to exist if there is something in it,
            // be it something that is not on this form.
            $isNeeded = $record->is_shared ? array_filter($own + Arr::only($rows->get($unit)?->getAttributes() ?? [], ['url', 'note'])) !== [] : in_array((string) $unit, array_map(strval(...), array_filter($chosen, is_scalar(...))), true);

            if ($isNeeded && ! $rows->has($unit)) {
                $record->units()->attach($unit, $own);
            } elseif ($isNeeded) {
                $rows[$unit]->update($own);
            } elseif ($rows->has($unit)) {
                $removed[] = $unit;
            }
        }

        // Last, because an editor who had no unit left on the item for a moment could not go on.
        foreach ($removed as $unit) {
            $record->units()->detach($unit);
        }
    }

    /**
     * Every unit, or which ones. An editor can only choose from the own units.
     *
     * @return array<Component>
     */
    protected static function visibility(): array
    {
        $units = static::units();
        $canShare = (bool) auth()->user()?->isAdmin();

        return [
            ...$canShare ? [
                Radio::make('is_shared')->label(__('Who sees it'))->boolean(__('Every unit'), __('Only these units:'))
                    ->default(true)
                    ->required()
                    ->visible(fn (?UnitContent $record): bool => $units->count() > 1 || ($record !== null && ! $record->is_shared))
                    ->dehydratedWhenHidden(),
            ] : [],
            CheckboxList::make('units')->label(Labels::field('units'))->hiddenLabel($canShare)
                ->options($units->pluck('name', 'id'))
                ->columns(2)
                ->default($units->count() === 1 ? [(string) $units->first()->getKey()] : [])
                ->visible(fn (Get $get): bool => ! $canShare || ! $get('is_shared'))
                // Nobody would see it without a unit. It is fine if that unit is in the trash now.
                ->required(fn (?UnitContent $record): bool => ! $record?->assignments()->whereNotIn('unit_id', $units->modelKeys())->exists()),
        ];
    }

    protected static function shortName(Unit $unit): string
    {
        return $unit->short_name ?: $unit->name;
    }

    protected static function visibilityColumn(): TextColumn
    {
        return TextColumn::make('visibility')->label(__('Who sees it'))->badge()
            ->state(fn (UnitContent $record): array => match (true) {
                $record->is_shared => [__('Every unit')],
                $record->units->isEmpty() => [__('Nobody')],
                default => $record->units->map(self::shortName(...))->all(),
            })
            ->color(fn (UnitContent $record): string => ! $record->is_shared && $record->units->isEmpty() ? 'danger' : ($record->is_shared ? 'gray' : 'primary'));
    }
}
