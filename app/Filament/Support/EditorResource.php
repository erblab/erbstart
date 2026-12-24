<?php

namespace App\Filament\Support;

use App\Models\Concerns\Sortable;
use App\Models\Record;
use App\Support\PlainText;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * A menu item for editing what is on the start page: a searchable list, a panel at the side with the form, and the
 * start page next to the form as it would become.
 *
 * state() and save() are each other's opposites. The form, the preview and the protection against overwriting each other
 * all use these two, so a new field has to be added to both.
 */
abstract class EditorResource extends Resource
{
    /** Other languages do not write every word with a capital. */
    protected static bool $hasTitleCaseModelLabel = false;

    /**
     * @return array<Component>
     */
    abstract protected static function fields(): array;

    /**
     * What the search looks at.
     *
     * @return list<?string>
     */
    abstract protected static function searchTexts(Model $record): array;

    /**
     * Where the item is on the start page: a CSS selector. Empty: it is not one certain place.
     */
    abstract public static function mark(Model $record): string;

    protected static function deleteHint(): string
    {
        return __('It goes to the trash and can be restored from there.');
    }

    /**
     * Whoever can do nothing here does not need the menu item either.
     */
    public static function canAccess(): bool
    {
        return parent::canAccess() && static::canCreate();
    }

    /**
     * Why the preview does not show the item although it could be saved.
     */
    public static function missingHint(): string
    {
        return __('With these settings the item is not on this page now.');
    }

    /**
     * Whether the preview can be switched between light and dark. Otherwise it follows the computer.
     */
    public static function previewsBothModes(): bool
    {
        return false;
    }

    /**
     * Whether the preview can show what an unknown network gets too, not only the pages of the units.
     *
     * @param  ?Model  $record  null: a new one
     */
    public static function previewsUnknownNetwork(?Model $record): bool
    {
        return false;
    }

    /**
     * What the form shows of the record.
     *
     * @return array<string, mixed>
     */
    public static function state(Model $record): array
    {
        return Arr::only($record->attributesToArray(), static::ownFields());
    }

    /**
     * Saves what is in the form. The preview calls it too, with values that nobody has checked yet: the models do that.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(Model $record, array $data): Model
    {
        $record->fill(Arr::only($data, static::ownFields()))->save();

        return $record;
    }

    /**
     * The fields that are columns of the record itself.
     *
     * @return list<string>
     */
    protected static function ownFields(): array
    {
        $model = static::getModel();

        // @phpstan-ignore method.notFound (every model of the program has rules)
        return array_keys((new $model)->rules());
    }

    /**
     * The list from left to right and from top to bottom, like the start page.
     */
    public static function inOrder(Builder $query): Builder
    {
        return $query->orderBy($query->qualifyColumn('sort_order'))->orderBy($query->qualifyColumn('id'));
    }

    /**
     * Records can only change places within the same group.
     */
    public static function orderGroup(Model $record): int
    {
        return 0;
    }

    /**
     * What to do instead of dragging a record into another group.
     */
    public static function otherGroupHint(): string
    {
        return '';
    }

    /**
     * Narrows the list down to what the user can put in order.
     */
    public static function onlyOrderable(Builder $query): Builder
    {
        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return self::panel($schema, static::fields(), static::save(...));
    }

    /**
     * The fields on the left, the preview on the right; on a phone below each other.
     *
     * @param  array<Component>  $fields
     * @param  Closure  $save  works like save()
     */
    protected static function panel(Schema $schema, array $fields, Closure $save): Schema
    {
        return $schema
            ->live(debounce: 500)
            // While typing only the panel is made again, not the list behind it.
            ->partiallyRender()
            ->columns(['default' => 1, 'lg' => 2])
            ->components([
                Group::make($fields)->columns(1),
                Preview::make(static::class, $save),
            ]);
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()
            ->modalHeading(fn (CreateAction $action): string => (string) $action->getLabel())
            ->slideOver()
            ->modalWidth(Width::SevenExtraLarge)
            ->successNotification(static::withView(...))
            ->using(fn (array $data): Model => static::save(new (static::getModel()), $data));
    }

    /**
     * The word about saving, with a way to the page where the item can be seen.
     */
    public static function withView(Notification $notification, Model $record): Notification
    {
        $unit = Preview::firstUnit($record);

        return $unit === null ? $notification : $notification->actions([
            Action::make('view')->label(__('View'))->link()->url("/{$unit->slug}", shouldOpenInNewTab: true),
        ]);
    }

    public static function table(Table $table): Table
    {
        $table = $table
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search): Builder => $query->whereKey(
                static::getEloquentQuery()->get()->filter(fn (Model $record): bool => PlainText::matches(static::searchTexts($record), $search))->modelKeys()
            ))
            ->defaultSort(fn (Builder $query): Builder => static::inOrder($query))
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->recordActions([
                EditLock::protect(EditAction::make(), static::state(...))
                    ->mutateRecordDataUsing(fn (Record $record): array => static::state($record))
                    ->using(fn (Record $record, array $data): Model => static::save($record, $data))
                    ->successNotification(static::withView(...))
                    ->slideOver()
                    ->modalWidth(Width::SevenExtraLarge),
                DeleteAction::make()->modalDescription(static::deleteHint()),
            ]);

        return in_array(Sortable::class, class_uses_recursive(static::getModel()), true) ? $table
            ->reorderable('sort_order')
            ->reorderRecordsTriggerAction(fn (Action $action, bool $isReordering): Action => $action->button()->label($isReordering ? __('Done with the order') : __('Change the order')))
            : $table;
    }
}
