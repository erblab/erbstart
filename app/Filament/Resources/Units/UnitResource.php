<?php

namespace App\Filament\Resources\Units;

use App\Exceptions\RuleViolation;
use App\Filament\Resources\Units\Pages\ManageUnits;
use App\Filament\Support\EditorResource;
use App\Filament\Support\IconSelect;
use App\Filament\Support\ModelField;
use App\Filament\Support\Preview;
use App\Models\Setting;
use App\Models\Unit;
use App\Support\Labels;
use App\Support\Network;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class UnitResource extends EditorResource
{
    protected static ?string $model = Unit::class;

    protected static ?string $slug = 'units';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 6;

    public static function getModelLabel(): string
    {
        return __('unit');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Units');
    }

    protected static function deleteHint(): string
    {
        return __('Its page disappears at once, and its computers count as an unknown network. Its links stay, and everything comes back if it is restored from the trash.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('networks');
    }

    /**
     * Its name on its own page, or its button where a unit is chosen.
     *
     * @param  Unit  $record
     */
    public static function mark(Model $record): string
    {
        return ".unit, .chooser a[href=\"/{$record->slug}?remember\"]";
    }

    /**
     * Only if a unit can be chosen there, counting the one that is just being added.
     */
    public static function previewsUnknownNetwork(?Model $record): bool
    {
        return Setting::current()->chooser_enabled && ! self::isSingle($record);
    }

    private static function isSingle(?Model $record): bool
    {
        return Unit::query()->count() + ($record?->exists ? 0 : 1) < 2;
    }

    /**
     * @param  Unit  $record
     */
    protected static function searchTexts(Model $record): array
    {
        return [$record->name, $record->short_name, $record->slug, $record->description, ...$record->networks->pluck('cidr')];
    }

    /**
     * @param  Unit  $record
     */
    public static function state(Model $record): array
    {
        return parent::state($record) + ['networks' => $record->networks()->orderBy('id')->pluck('cidr')->implode("\n")];
    }

    /**
     * @param  Unit  $record
     */
    public static function save(Model $record, array $data): Model
    {
        parent::save($record, $data);

        $typed = collect(self::lines($data['networks'] ?? null))
            ->map(fn (string $line): string => (string) (Network::parse($line) ?? throw new RuleViolation(__('":network" is not a valid network. Example: 192.0.2.0/24', ['network' => $line]))))
            ->unique();

        $record->networks()->whereNotIn('cidr', $typed)->get()->each(fn (Model $network) => $network->delete());
        $typed->diff($record->networks()->pluck('cidr'))->each(fn (string $cidr) => $record->networks()->create(['cidr' => $cidr]));

        return $record->unsetRelation('networks');
    }

    /**
     * @return list<string>
     */
    private static function lines(mixed $text): array
    {
        return preg_split('/[\s,;]+/', is_string($text) ? $text : '', flags: PREG_SPLIT_NO_EMPTY) ?: [];
    }

    protected static function fields(): array
    {
        return [
            ModelField::text(Unit::class, 'name')
                // A suggestion for a new unit, until the address part is written by hand.
                ->afterStateUpdated(function (string $operation, Get $get, Set $set, mixed $old, mixed $state): void {
                    if ($operation === 'create' && in_array($get('slug'), [null, '', self::suggestion($old)], true)) {
                        $set('slug', self::suggestion($state));
                    }
                }),
            ModelField::text(Unit::class, 'short_name')->helperText(__('Only a caption, in the title of the browser tab and on the lists of the editor. The address of the page comes from the address part.')),
            ModelField::text(Unit::class, 'slug')->prefix('/')
                ->helperText(__('The page of the unit is at this address, from other networks too unless that is switched off at the look. Lower-case letters without accents, digits and hyphens.')),
            Textarea::make('networks')->label(Labels::table('unit_networks'))->rows(4)->autosize()->maxLength(20000)
                ->placeholder("192.0.2.0/24\n2001:db8:1::/48")
                ->helperText(__('One on each line, IPv4 or IPv6. Computers on these networks get the page of this unit. If several units match, the narrowest network wins.'))
                ->rule(fn (): callable => function (string $attribute, mixed $value, callable $fail): void {
                    foreach (self::lines($value) as $line) {
                        Network::parse($line) ?? $fail(__('":network" is not a valid network. Example: 192.0.2.0/24', ['network' => $line]));
                    }
                }),
            ModelField::of(Toggle::make('download_enabled'), Unit::class)->default(true)
                ->helperText(__('A button at the bottom of the page saves it as a single file that opens without the internet too. Switched off, there is no file at its address either.')),
            self::choosing(),
        ];
    }

    /**
     * What a visitor sees of the unit while choosing. It is nowhere else, so the preview turns to it by itself.
     */
    private static function choosing(): Section
    {
        $showIt = fn (Set $set, ?Model $record) => self::previewsUnknownNetwork($record) ? $set(Preview::UNIT, Preview::UNKNOWN) : null;

        return Section::make(__('Where a unit is chosen'))->compact()
            ->description(fn (?Model $record): string => match (true) {
                self::isSingle($record) => __('There is a single unit, so this has no effect.'),
                ! Setting::current()->chooser_enabled => __('Choosing a unit is switched off at the look, so they are not shown now.'),
                default => __('Visitors from an unknown network see them next to the name of the unit. Both can be left empty.'),
            })
            ->schema([
                IconSelect::make(Unit::class)->afterStateUpdated($showIt),
                ModelField::text(Unit::class, 'description')->helperText(__('A few words, for example what the unit does.'))->afterStateUpdated($showIt),
            ]);
    }

    private static function suggestion(mixed $name): string
    {
        return trim(Str::limit(Str::slug(is_string($name) ? $name : ''), 32, ''), '-');
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('name')->label(Labels::field('name'))->description(fn (Unit $record): ?string => $record->description)->weight('medium')->wrap(),
            TextColumn::make('short_name')->label(Labels::field('short_name'))->placeholder('–')->visibleFrom('md'),
            TextColumn::make('slug')->label(Labels::field('slug'))->formatStateUsing(fn (string $state): string => "/{$state}")->color('gray'),
            TextColumn::make('networks.cidr')->label(Labels::table('unit_networks'))->badge()->color('gray')->limitList(4)->placeholder('–')->visibleFrom('md'),
            IconColumn::make('download_enabled')->label(Labels::field('download_enabled'))->boolean()->visibleFrom('md'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUnits::route('/')];
    }
}
