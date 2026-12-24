<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Filament\Support\EditorResource;
use App\Filament\Support\IconSelect;
use App\Filament\Support\ModelField;
use App\Models\Category;
use App\Support\Labels;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CategoryResource extends EditorResource
{
    protected static ?string $model = Category::class;

    protected static ?string $slug = 'categories';

    protected static ?string $recordTitleAttribute = 'title';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('category');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Categories');
    }

    protected static function deleteHint(): string
    {
        return __('Only an empty category can be deleted. It goes to the trash and can be restored from there.');
    }

    public static function missingHint(): string
    {
        return __('An empty category is not on the page. It appears as soon as it has a link that this unit sees.');
    }

    /**
     * @param  Category  $record
     */
    public static function mark(Model $record): string
    {
        return "[data-category=\"{$record->id}\"]";
    }

    /**
     * @param  Category  $record
     */
    public static function orderGroup(Model $record): int
    {
        return $record->column;
    }

    public static function otherGroupHint(): string
    {
        return __('Dragging keeps the category in its column. To put it into another one, edit the category.');
    }

    public static function inOrder(Builder $query): Builder
    {
        return parent::inOrder($query->orderBy('column'));
    }

    /**
     * @param  Category  $record
     */
    protected static function searchTexts(Model $record): array
    {
        return [$record->title];
    }

    protected static function fields(): array
    {
        return [
            ModelField::text(Category::class, 'title'),
            IconSelect::make(Category::class),
            ModelField::of(Select::make('column'), Category::class)
                ->options(['1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5'])
                ->default(1)
                ->selectablePlaceholder(false)
                ->helperText(__('Counted from the left. If the page has fewer columns, the category goes into the last one.')),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('links'))
            ->columns([
                TextColumn::make('title')->label(Labels::field('title'))->weight('medium')->wrap(),
                TextColumn::make('icon')->label(Labels::field('icon'))->html()->formatStateUsing(fn (string $state): string => IconSelect::label($state))->placeholder('–')->visibleFrom('md'),
                TextColumn::make('links_count')->label(Labels::table('links')),
            ])
            ->groups([
                Group::make('column')->titlePrefixedWithLabel(false)
                    ->getTitleFromRecordUsing(fn (Category $record): string => __('Column :number', ['number' => $record->column]))
                    ->orderQueryUsing(fn (Builder $query): Builder => self::inOrder($query)),
            ])
            ->defaultGroup('column')
            ->groupingSettingsHidden();
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
