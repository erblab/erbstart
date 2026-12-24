<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use App\Support\Labels;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Who changed what and when. Read-only, for admins.
 */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $slug = 'log';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): string
    {
        return __('System');
    }

    public static function getModelLabel(): string
    {
        return __('log entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Log');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('created_at')->label(__('Time'))->state(fn (AuditLog $record): string => $record->localTime()),
                TextColumn::make('user_name')->label(__('Who'))->state(fn (AuditLog $record): string => $record->who())->wrap(),
                TextColumn::make('event')->label(__('What happened'))->badge()
                    ->formatStateUsing(fn (string $state): string => Labels::events()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'created', 'restored' => 'success',
                        'deleted', 'force_deleted', 'login_failed' => 'danger',
                        'updated' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('subject_label')->label(__('Item'))->wrap()
                    ->description(fn (AuditLog $record): ?string => $record->subject_type ? Labels::table($record->subject_type) : null),
                TextColumn::make('changes')->label(__('Change'))->wrap()
                    ->state(fn (AuditLog $record): array => array_map(fn (string $line): string => Str::limit($line, 300), $record->changeLines()))
                    ->listWithLineBreaks()->limitList(5)->expandableLimitedList(),
            ])
            ->filters([
                SelectFilter::make('event')->label(__('What happened'))->options(fn (): array => Labels::events()),
                SelectFilter::make('subject_type')->label(__('Type'))
                    ->options(fn (): array => AuditLog::query()->whereNotNull('subject_type')->distinct()->pluck('subject_type')
                        ->mapWithKeys(fn (string $table): array => [$table => Labels::table($table)])->sort()->all()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
