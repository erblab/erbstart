<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\Badge;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Record;
use App\Models\Unit;
use App\Models\User;
use App\Support\Labels;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Everything deleted, on one list. An editor only sees what they may restore, and not who deleted it.
 */
class Trash extends Page implements HasTable
{
    use InteractsWithTable;

    /** @var list<class-string<Record|User>> */
    public const MODELS = [Unit::class, Category::class, Link::class, Badge::class, QuickLink::class, FooterLink::class, Message::class, User::class];

    protected static ?string $slug = 'trash';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('restoreAny', Link::class) ?? false;
    }

    public static function getNavigationGroup(): string
    {
        return __('System');
    }

    public static function getNavigationLabel(): string
    {
        return __('Trash');
    }

    public function getTitle(): string
    {
        return __('Trash');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (array $filters, int|string $page, int|string $recordsPerPage): LengthAwarePaginator {
                $records = $this->trashed($filters['type']['value'] ?? null);

                return new LengthAwarePaginator($records->forPage((int) $page, (int) $recordsPerPage), $records->count(), (int) $recordsPerPage, (int) $page);
            })
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('type')->label(__('Type'))->badge()->color('gray'),
                TextColumn::make('name')->label(__('Name'))->wrap(),
                TextColumn::make('deleted_at')->label(__('Deleted')),
                TextColumn::make('deleted_by')->label(__('Who'))->placeholder('–')->visible(fn (): bool => (bool) auth()->user()?->isAdmin()),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('Type'))
                    ->options(fn (): array => $this->models()->map(fn (string $model, string $table): string => Labels::table($table))->sort()->all()),
            ])
            ->recordActions([
                Action::make('restore')->label(__('Restore'))->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->databaseTransaction()
                    ->action(function (array $record): void {
                        $this->find($record)->restore();
                        $this->flushCachedTableRecords();
                        Notification::make()->success()->title(__('":name" has been restored', ['name' => $record['name']]))->send();
                    }),
                Action::make('forceDelete')->label(__('Delete for good'))->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn (): bool => (bool) auth()->user()?->isAdmin())
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => __('Delete ":name" for good', ['name' => $record['name']]))
                    ->modalDescription(__('This cannot be undone. The log keeps its last data, except for secrets.'))
                    ->modalSubmitActionLabel(__('Delete for good'))
                    ->databaseTransaction()
                    ->action(function (array $record): void {
                        $this->find($record)->forceDelete();
                        $this->flushCachedTableRecords();
                        Notification::make()->success()->title(__('":name" has been deleted for good', ['name' => $record['name']]))->send();
                    }),
            ])
            ->emptyStateHeading(__('The trash is empty'))
            ->emptyStateIcon(Heroicon::OutlinedTrash);
    }

    /**
     * The latest first.
     */
    private function trashed(mixed $type): Collection
    {
        $user = auth()->user();
        $deletedBy = $user->isAdmin()
            ? AuditLog::query()->where('event', 'deleted')->orderBy('id')->get(['subject_type', 'subject_id', 'user_name', 'source'])
                ->mapWithKeys(fn (AuditLog $log): array => ["{$log->subject_type}:{$log->subject_id}" => $log->who()])
            : collect();

        return $this->models()
            ->when(is_string($type) && $type !== '', fn (Collection $models): Collection => $models->only([$type]))
            ->flatMap(fn (string $model, string $table): Collection => $model::onlyTrashed()->get()->toBase()
                ->filter(fn (Record|User $record): bool => $user->can('restore', $record))
                ->map(fn (Record|User $record): array => [
                    '__key' => "{$table}:{$record->getKey()}",
                    'type' => Labels::table($table),
                    'name' => $record->recordLabel(),
                    'sort' => $record->deleted_at->getTimestamp(),
                    'deleted_at' => $record->deleted_at->copy()->setTimezone(config('app.display_timezone'))->isoFormat('L LT'),
                    'deleted_by' => $deletedBy["{$table}:{$record->getKey()}"] ?? null,
                ]))
            ->sortByDesc('sort')
            ->keyBy('__key');
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function find(array $record): Record|User
    {
        [$table, $id] = explode(':', $record['__key']);

        return $this->models()[$table]::onlyTrashed()->findOrFail($id);
    }

    /**
     * Model classes by table name.
     */
    private function models(): Collection
    {
        return collect(self::MODELS)->mapWithKeys(fn (string $model): array => [(new $model)->getTable() => $model]);
    }
}
