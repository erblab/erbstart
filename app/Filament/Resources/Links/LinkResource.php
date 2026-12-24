<?php

namespace App\Filament\Resources\Links;

use App\Filament\Resources\Links\Pages\ManageLinks;
use App\Filament\Support\ContentResource;
use App\Filament\Support\EditLock;
use App\Filament\Support\ModelField;
use App\Models\Assignments\LinkUnit;
use App\Models\Assignments\UnitAssignment;
use App\Models\Badge;
use App\Models\Category;
use App\Models\Link;
use App\Models\Unit;
use App\Support\Labels;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class LinkResource extends ContentResource
{
    protected static ?string $model = Link::class;

    protected static ?string $slug = 'links';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('link');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Links');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category', 'badges']);
    }

    /**
     * @param  Link  $record
     */
    public static function mark(Model $record): string
    {
        return "[data-link=\"{$record->id}\"]";
    }

    /**
     * @param  Link  $record
     */
    public static function orderGroup(Model $record): int
    {
        return $record->category_id;
    }

    public static function otherGroupHint(): string
    {
        return __('Dragging keeps the link in its category. To put it into another one, edit the link.');
    }

    public static function inOrder(Builder $query): Builder
    {
        foreach (['column', 'sort_order', 'id'] as $field) {
            $query->orderBy(Category::query()->select($field)->whereColumn('categories.id', 'links.category_id'));
        }

        return parent::inOrder($query);
    }

    /**
     * @param  Link  $record
     */
    protected static function searchTexts(Model $record): array
    {
        return [$record->name, $record->label, $record->url, $record->help_url, $record->help_text, $record->note, $record->category->title ?? null,
            ...$record->badges->pluck('label'), ...$record->assignments->pluck('url'), ...$record->assignments->pluck('note')];
    }

    /**
     * @param  Link  $record
     */
    public static function state(Model $record): array
    {
        $badges = $record->badges()->orderBy('sort_order')->orderBy('id')->get();

        return parent::state($record) + self::ownState($record) + [
            'badges' => $badges->map(fn (Badge $badge): array => ['id' => $badge->id, ...Arr::only($badge->attributesToArray(), ['label', 'url', 'hint', 'is_shared']), 'units' => self::badgeUnits($badge)])->all(),
            'known_badges' => $badges->modelKeys(),
        ];
    }

    /**
     * @param  Link  $record
     * @return array{own: array<int, array{url: ?string, note: ?string}>} the different address and note of each unit
     */
    private static function ownState(Model $record): array
    {
        $rows = $record->assignments()->get()->keyBy('unit_id');

        return ['own' => self::units()->mapWithKeys(fn (Unit $unit): array => [$unit->id => ['url' => $rows->get($unit->id)?->getAttribute('url'), 'note' => $rows->get($unit->id)?->getAttribute('note')]])->all()];
    }

    /**
     * @param  Link  $record
     * @return array{own: array<int, array{note: ?string}>}
     */
    private static function ownNotes(Model $record): array
    {
        return ['own' => array_map(fn (array $own): array => Arr::only($own, ['note']), self::ownState($record)['own'])];
    }

    /**
     * The units that have an address or a note of their own on the link.
     *
     * @return list<string>
     */
    private static function different(Link $record): array
    {
        $rows = $record->assignments->filter(fn (UnitAssignment $row): bool => filled($row->getAttribute('url')) || filled($row->getAttribute('note')));

        return $rows->isEmpty() ? [] : once(fn (): Collection => self::units())->whereIn('id', $rows->pluck('unit_id'))->map(self::shortName(...))->values()->all();
    }

    /**
     * @return list<string>
     */
    private static function badgeUnits(Badge $badge): array
    {
        return array_values(array_map(strval(...), array_intersect(self::units()->modelKeys(), $badge->assignments()->pluck('unit_id')->all())));
    }

    /**
     * @param  Link  $record
     */
    public static function save(Model $record, array $data): Model
    {
        parent::save($record, $data);
        self::saveBadges($record, $data['badges'] ?? [], $data['known_badges'] ?? []);

        return $record;
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $items  in their order
     * @param  array<array-key, mixed>  $known  ids of the badges that were on the form when it was opened
     */
    private static function saveBadges(Link $record, array $items, array $known): void
    {
        $kept = [];

        foreach ($items as $item) {
            $id = $item['id'] ?? null;
            $badge = blank($id) ? new Badge(['link_id' => $record->id]) : $record->badges()->withTrashed()->whereKey(is_scalar($id) ? $id : 0)->firstOrFail();

            // Someone else has deleted it in the meantime, but whoever saves now has been told and wants to keep it.
            if ($badge->trashed()) {
                $badge->restore();
            }

            $badge->fill(Arr::only($item, ['label', 'url', 'hint', 'is_shared']))->save();
            self::saveUnits($badge, $item['units'] ?? []);
            $kept[] = $badge->id;
        }

        // Only what was taken off this form. A badge that someone else has added since stays.
        $record->badges()->whereKey(array_filter($known, is_scalar(...)))->whereKeyNot($kept)->get()->each(fn (Badge $badge) => $badge->delete());
        Badge::reorder($kept);
    }

    protected static function fields(): array
    {
        return [
            ModelField::text(Link::class, 'name'),
            ModelField::text(Link::class, 'label')->label(__('Label in brackets'))->helperText(__('It is shown after the name, for example the version or the place.')),
            ModelField::text(Link::class, 'url')->placeholder('https://')->helperText(__('A link can do without an address, for example if only its note matters.')),
            ModelField::text(Link::class, 'help_url')->helperText(__('A description, or whom to ask. It is a question mark, an envelope or a telephone next to the link.')),
            ModelField::area(Link::class, 'help_text')->helperText(__('It opens at the question mark next to the link. If there is a help link too, it is inside.')),
            ModelField::formatted(Link::class, 'note'),
            ModelField::of(Toggle::make('is_highlighted'), Link::class),
            ModelField::of(Select::make('category_id'), Link::class)
                ->options(self::categories(...))
                ->default(fn (): ?int => array_key_first(self::categories()))
                ->selectablePlaceholder(false),
            ...self::visibility(),
            self::badges(),
            self::ownValues(),
        ];
    }

    /**
     * @return array<int, string> titles by id, in the order of the page
     */
    private static function categories(): array
    {
        return Category::query()->orderBy('column')->orderBy('sort_order')->orderBy('id')->pluck('title', 'id')->all();
    }

    private static function badges(): Component
    {
        $units = self::units();

        return Section::make(Labels::table('badges'))->description(__('Small extra links under the link.'))->compact()->schema([
            Hidden::make('known_badges')->default([]),
            Repeater::make('badges')->hiddenLabel()->label(Labels::table('badges'))
                ->defaultItems(0)
                ->addActionLabel(__('Add a badge'))
                ->collapsed()
                ->itemLabel(fn (array $state): ?string => is_string($state['label'] ?? null) ? $state['label'] : null)
                ->columns(['default' => 1, 'sm' => 2])
                ->schema([
                    Hidden::make('id'),
                    ModelField::text(Badge::class, 'label'),
                    ModelField::text(Badge::class, 'hint'),
                    ModelField::text(Badge::class, 'url')->columnSpanFull(),
                    Toggle::make('is_shared')->label(__('Visible wherever the link is'))->default(true)->columnSpanFull()
                        ->visible(fn (Get $get): bool => $units->count() > 1 || ! $get('is_shared'))
                        ->dehydratedWhenHidden(),
                    CheckboxList::make('units')->label(__('Only in these units:'))->options($units->pluck('name', 'id'))->columns(2)->columnSpanFull()
                        ->visible(fn (Get $get): bool => ! $get('is_shared')),
                ]),
        ]);
    }

    /**
     * The address and the note that are different in a unit. For each unit where the link is visible, in fields of its own.
     */
    private static function ownValues(): Component
    {
        $units = self::units();

        return Section::make(__('Different in a unit'))
            ->description(__('Only what differs. An empty field means the common value above.'))
            ->compact()
            ->collapsed(fn (?Link $record): bool => ! self::hasOwnValues($record))
            ->visible(fn (?Link $record): bool => $units->count() > 1 || self::hasOwnValues($record))
            ->schema($units->map(fn (Unit $unit): Component => self::ownFieldset($unit)
                ->visible(fn (Get $get): bool => (bool) $get('is_shared') || in_array((string) $unit->id, array_map(strval(...), (array) $get('units')), true)))->all());
    }

    private static function hasOwnValues(?Link $record): bool
    {
        return (bool) $record?->assignments()->get()->contains(fn (UnitAssignment $row): bool => filled($row->getAttribute('url')) || filled($row->getAttribute('note')));
    }

    private static function ownFieldset(Unit $unit): Fieldset
    {
        return Fieldset::make($unit->name)->columns(1)->schema([
            ModelField::text(LinkUnit::class, 'url', "own.{$unit->id}.url")->placeholder(fn (Get $get): ?string => $get('url')),
            self::ownNote($unit),
        ]);
    }

    private static function ownNote(Unit $unit): Field
    {
        return ModelField::formatted(LinkUnit::class, 'note', "own.{$unit->id}.note")->placeholder(fn (Get $get, ?Link $record): ?string => $get('note') ?? $record?->note);
    }

    /**
     * On a link that others see too, an editor can give the note of the own units, and nothing else.
     */
    private static function ownAction(): Action
    {
        return EditLock::protect(Action::make('own'), self::ownNotes(...))
            ->label(__('Own note'))
            ->icon(Heroicon::OutlinedPencil)
            ->visible(fn (Link $record): bool => ! auth()->user()->can('update', $record))
            ->slideOver()
            ->modalWidth(Width::SevenExtraLarge)
            ->modalHeading(fn (Link $record): string => $record->name)
            ->modalDescription(__('Other units see this link too, so only an admin can change it. Here you can give the note of your unit.'))
            ->modalSubmitActionLabel(__('Save'))
            ->fillForm(self::ownNotes(...))
            ->schema(fn (Schema $schema): Schema => self::panel($schema, self::units()->map(fn (Unit $unit): Component => Fieldset::make($unit->name)->columns(1)->schema([self::ownNote($unit)]))->all(), self::saveOwn(...)))
            ->successNotificationTitle(__('Saved'))
            ->successNotification(static::withView(...))
            ->action(function (Action $action, Link $record, array $data): void {
                self::saveOwn($record, $data);
                $action->success();
            });
    }

    /**
     * @param  Link  $record
     * @param  array<string, mixed>  $data
     */
    public static function saveOwn(Model $record, array $data): Model
    {
        self::saveUnits($record, $record->assignments()->pluck('unit_id')->all(), array_map(fn (array $own): array => Arr::only($own, ['note']), $data['own'] ?? []));

        return $record;
    }

    public static function table(Table $table): Table
    {
        $table = parent::table($table);

        return $table
            ->columns([
                TextColumn::make('name')->label(Labels::field('name'))->weight('medium')->wrap()
                    ->description(fn (Link $record): ?string => $record->label),
                TextColumn::make('url')->label(Labels::field('url'))->limit(50)->color('gray')->placeholder('–')->visibleFrom('lg'),
                TextColumn::make('badges.label')->label(Labels::table('badges'))->badge()->color('gray')->limitList(3)->visibleFrom('xl'),
                TextColumn::make('is_highlighted')->label(Labels::field('is_highlighted'))->state(fn (Link $record): ?string => $record->is_highlighted ? __('yes') : null)->visibleFrom('xl'),
                self::visibilityColumn(),
                TextColumn::make('different')->label(__('Different'))->tooltip(__('These units have an address or a note of their own.'))->badge()->color('warning')->state(self::different(...))->visibleFrom('md')
                    ->visible(fn (): bool => self::units()->isNotEmpty()),
            ])
            ->groups([
                Group::make('category_id')->label(Labels::field('category_id'))->titlePrefixedWithLabel(false)
                    ->getTitleFromRecordUsing(fn (Link $record): string => $record->category->title)
                    ->orderQueryUsing(fn (Builder $query): Builder => self::inOrder($query)),
            ])
            ->defaultGroup('category_id')
            ->groupingSettingsHidden()
            ->emptyStateDescription(fn (): ?string => Category::query()->exists() ? null : __('Links go into categories, so an admin has to add a category first.'))
            ->filters([
                SelectFilter::make('category_id')->label(Labels::field('category_id'))->options(self::categories(...)),
                SelectFilter::make('unit')->label(Labels::field('unit_id'))->options(fn (): array => self::units()->pluck('name', 'id')->all())
                    // @phpstan-ignore method.notFound (a scope of UnitContent)
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) || ! is_scalar($data['value']) ? $query : $query->visibleInAny([(int) $data['value']]))
                    ->visible(fn (): bool => self::units()->count() > 1),
            ])
            ->recordActions([self::ownAction(), ...$table->getRecordActions()])
            ->recordAction(fn (Link $record): string => auth()->user()->can('update', $record) ? 'edit' : 'own');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLinks::route('/')];
    }
}
