<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Records in an order set by hand. A new one goes to the end.
 *
 * @property int $sort_order
 */
trait Sortable
{
    protected static function bootSortable(): void
    {
        static::creating(function (self $record): void {
            $record->sort_order ??= (int) static::withTrashed()->max('sort_order') + 1;
        });
    }

    /**
     * Puts the listed records in the given order. They share out the places they had among themselves, so the others do
     * not move, and nothing has to be written for them. Records are found by their id, never by their place on the list.
     * Goes into the log like any other change.
     *
     * @param  list<int>  $ids
     */
    public static function reorder(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            $records = static::query()->orderBy('sort_order')->orderBy('id')->get()->keyBy(fn (self $record): int => $record->getKey());
            $listed = array_filter(array_unique($ids), fn (int $id): bool => $records->has($id));
            $waiting = $listed;
            $order = [];
            $places = [];

            foreach ($records as $id => $record) {
                $order[] = in_array($id, $listed, true) ? array_shift($waiting) : $id;
                // Two with the same place, which only a damaged table can have, move apart.
                $places[] = max($record->sort_order, (end($places) ?: 0) + 1);
            }

            foreach ($order as $index => $id) {
                $records[$id]->update(['sort_order' => $places[$index]]);
            }
        });
    }
}
