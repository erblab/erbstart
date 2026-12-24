<?php

namespace App\Filament\Support;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Tables\Grouping\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

/**
 * The page of a menu item. Dragging goes through the models, so that the rights, the log and publishing apply to it too,
 * and it is refused if the order has changed since the browser got the list.
 */
abstract class ManageContent extends ManageRecords
{
    use TellsWhenItemIsGone;

    /**
     * The order the browser shows while dragging: id and group.
     *
     * @var list<string>
     */
    #[Locked]
    public array $shownOrder = [];

    protected function getHeaderActions(): array
    {
        return [static::getResource()::createAction()];
    }

    public function dehydrate(): void
    {
        $this->shownOrder = $this->isTableReordering() ? $this->order() : [];
    }

    /**
     * @param  array<int | string>  $order
     */
    #[Exposed]
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        if (! $this->isTableReordering()) {
            return;
        }

        DB::transaction(function () use ($order): void {
            $this->flushCachedTableRecords();

            if ($this->order() !== $this->shownOrder) {
                Notification::make()->warning()->persistent()->title(__('Someone else has changed the list in the meantime, so the new order is not saved'))
                    ->body(__('You see the present order now. Drag the item again if it is still needed.'))->send();

                return;
            }

            $resource = static::getResource();
            $groups = $this->getTableRecords()->mapWithKeys($this->groupById(...));
            $dragged = collect($order)->map(fn (int|string $id): int => (int) $id)->filter(fn (int $id): bool => $groups->has($id));
            $ids = $dragged->groupBy(fn (int $id): int => $groups[$id]);
            $ids->each(fn (Collection $ids) => $resource::getModel()::reorder($ids->all()));

            // One of them was dropped among the records of another group, and is now back in its own.
            if ($dragged->map(fn (int $id): int => $groups[$id])->chunkWhile(fn (int $group, int $key, Collection $before): bool => $group === $before->last())->count() > $ids->count()) {
                Notification::make()->info()->title($resource::otherGroupHint())->send();
            }
        });

        $this->flushCachedTableRecords();
    }

    /**
     * Filament would hide the headings of the groups while ordering, although records can only move within a group.
     */
    public function getTableGrouping(): ?Group
    {
        return $this->isTableReordering() ? $this->getTable()->getDefaultGroup() : parent::getTableGrouping();
    }

    protected function applySortingToTableQuery(Builder $query): Builder
    {
        $resource = static::getResource();

        return $this->isTableReordering() ? $resource::inOrder($resource::onlyOrderable($query)) : parent::applySortingToTableQuery($query);
    }

    /**
     * @return list<string>
     */
    private function order(): array
    {
        return $this->getTableRecords()->map(fn (Model $record): string => json_encode($this->groupById($record), JSON_THROW_ON_ERROR))->values()->all();
    }

    /**
     * @return array<int, int>
     */
    private function groupById(Model $record): array
    {
        return [(int) $record->getKey() => static::getResource()::orderGroup($record)];
    }
}
