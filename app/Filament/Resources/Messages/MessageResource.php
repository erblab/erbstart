<?php

namespace App\Filament\Resources\Messages;

use App\Enums\Severity;
use App\Filament\Resources\Messages\Pages\ManageMessages;
use App\Filament\Support\ContentResource;
use App\Filament\Support\ModelField;
use App\Models\Message;
use App\Support\Labels;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MessageResource extends ContentResource
{
    protected static ?string $model = Message::class;

    protected static ?string $slug = 'messages';

    protected static ?string $recordTitleAttribute = 'title';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return __('message');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Messages');
    }

    /**
     * @param  Message  $record
     */
    public static function mark(Model $record): string
    {
        return "[data-message=\"{$record->id}\"]";
    }

    /**
     * The start page orders them by severity; here the latest is the first.
     */
    public static function inOrder(Builder $query): Builder
    {
        return $query->orderByDesc('id');
    }

    /**
     * @param  Message  $record
     */
    protected static function searchTexts(Model $record): array
    {
        return [$record->title, $record->body];
    }

    protected static function fields(): array
    {
        return [
            ModelField::text(Message::class, 'title'),
            ModelField::area(Message::class, 'body'),
            Radio::make('severity')->label(Labels::field('severity'))->options(Severity::class)->default(Severity::Info)->inline()->required(),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                ModelField::of(DatePicker::make('starts_on'), Message::class)->helperText(__('Visible from the start of this day. Empty: at once.')),
                ModelField::of(DatePicker::make('ends_on'), Message::class)->afterOrEqual('starts_on')->helperText(__('Visible until the end of this day. Empty: until it is switched off.')),
            ]),
            ModelField::of(Toggle::make('is_active'), Message::class)->default(true),
            ...self::visibility(),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('title')->label(Labels::field('title'))->weight('medium')->wrap()->description(fn (Message $record): ?string => str((string) $record->body)->limit(100)->value() ?: null),
            TextColumn::make('severity')->label(Labels::field('severity'))->badge()->visibleFrom('md')
                ->color(fn (Severity $state): string => match ($state) {
                    Severity::Info => 'info',
                    Severity::Warning => 'warning',
                    Severity::Critical => 'danger',
                }),
            TextColumn::make('state')->label(__('State'))->state(self::when(...)),
            self::visibilityColumn(),
        ]);
    }

    /**
     * Whether visitors see it today, and if not, why.
     */
    private static function when(Message $record): string
    {
        $today = now()->setTimezone(config('app.display_timezone'))->format('Y-m-d');
        $day = fn (string $date): string => CarbonImmutable::parse($date)->locale(app()->getLocale())->isoFormat('L');

        return match (true) {
            ! $record->is_active => __('Switched off'),
            $record->starts_on > $today => __('Visible from :day', ['day' => $day((string) $record->starts_on)]),
            $record->ends_on !== null && $record->ends_on < $today => __('Ended on :day', ['day' => $day($record->ends_on)]),
            $record->ends_on !== null => __('Visible until :day', ['day' => $day($record->ends_on)]),
            default => __('Visible'),
        };
    }

    public static function getPages(): array
    {
        return ['index' => ManageMessages::route('/')];
    }
}
