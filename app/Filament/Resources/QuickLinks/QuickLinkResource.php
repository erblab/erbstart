<?php

namespace App\Filament\Resources\QuickLinks;

use App\Filament\Resources\QuickLinks\Pages\ManageQuickLinks;
use App\Filament\Support\ContentResource;
use App\Filament\Support\IconSelect;
use App\Filament\Support\ModelField;
use App\Models\QuickLink;
use App\Support\Labels;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class QuickLinkResource extends ContentResource
{
    protected static ?string $model = QuickLink::class;

    protected static ?string $slug = 'quick-links';

    protected static ?string $recordTitleAttribute = 'label';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('quick link');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Quick links');
    }

    /**
     * @param  QuickLink  $record
     */
    public static function mark(Model $record): string
    {
        return "[data-quick=\"{$record->id}\"]";
    }

    /**
     * @param  QuickLink  $record
     */
    protected static function searchTexts(Model $record): array
    {
        return [$record->label, $record->url];
    }

    protected static function fields(): array
    {
        return [
            ModelField::text(QuickLink::class, 'label'),
            ModelField::text(QuickLink::class, 'url')->placeholder('https://'),
            IconSelect::make(QuickLink::class),
            ...self::visibility(),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('label')->label(Labels::field('label'))->weight('medium')->wrap(),
            TextColumn::make('icon')->label(Labels::field('icon'))->html()->formatStateUsing(fn (string $state): string => IconSelect::label($state))->placeholder('–')->visibleFrom('md'),
            TextColumn::make('url')->label(Labels::field('url'))->limit(60)->color('gray')->visibleFrom('md'),
            self::visibilityColumn(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageQuickLinks::route('/')];
    }
}
