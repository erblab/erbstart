<?php

namespace App\Filament\Resources\FooterLinks;

use App\Filament\Resources\FooterLinks\Pages\ManageFooterLinks;
use App\Filament\Support\ContentResource;
use App\Filament\Support\IconSelect;
use App\Filament\Support\ModelField;
use App\Models\FooterLink;
use App\Support\Labels;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class FooterLinkResource extends ContentResource
{
    protected static ?string $model = FooterLink::class;

    protected static ?string $slug = 'footer-links';

    protected static ?string $recordTitleAttribute = 'label';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3BottomLeft;

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('footer link');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Footer links');
    }

    /**
     * @param  FooterLink  $record
     */
    public static function mark(Model $record): string
    {
        return "[data-footer=\"{$record->id}\"]";
    }

    /**
     * @param  FooterLink  $record
     */
    protected static function searchTexts(Model $record): array
    {
        return [$record->label, $record->url];
    }

    protected static function fields(): array
    {
        return [
            ModelField::text(FooterLink::class, 'label'),
            ModelField::text(FooterLink::class, 'url')->placeholder('https://'),
            IconSelect::make(FooterLink::class),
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
        return ['index' => ManageFooterLinks::route('/')];
    }
}
