<?php

namespace App\Filament\Support;

use App\Models\AuditLog;
use App\Models\Badge;
use App\Models\Unit;
use App\Support\Labels;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Two people editing at once: saving never silently overwrites what someone else changed since the form was opened.
 *
 * The version of a record is its latest log entry, because the log holds every change. On a conflict the save stops.
 * Fields the user did not touch are refreshed, what the user typed stays, and the next save goes through.
 *
 * Every EditAction gets it automatically (AppServiceProvider). A page with a form of its own calls start() and check().
 */
class EditLock
{
    /** Lives inside the form's state; no field belongs to it, so it never gets among the data to save. */
    private const KEY = '_lock';

    /**
     * @template T of Action
     *
     * @param  T  $action
     * @param  ?callable  $state  what the form shows of the record, if not simply its columns
     * @return T
     */
    public static function protect(Action $action, ?callable $state = null): Action
    {
        return $action
            ->databaseTransaction()
            ->afterFormFilled(fn (Action $action, Component $livewire, ?Model $record) => $record && self::start($record, $livewire, self::path($action)))
            ->before(function (Action $action, Component $livewire, ?Model $record) use ($state): void {
                if ($record !== null) {
                    self::check($record, $livewire, self::path($action), function (array $fields) use ($action, $livewire, $record, $state): void {
                        // @phpstan-ignore method.notFound (a method of the pages that can show action windows)
                        $schema = (fn () => $this->getMountedActionSchema(mountedAction: $action))->call($livewire);
                        $schema?->fillPartially($state ? $state($record) : $record->attributesToArray(), $fields);
                    });
                }
            });
    }

    private static function path(Action $action): string
    {
        return "mountedActions.{$action->getNestingIndex()}.data";
    }

    /**
     * Remembers the state the editing started from.
     */
    public static function start(Model $record, Component $livewire, string $path): void
    {
        data_set($livewire, "{$path}.".self::KEY, [
            'version' => (int) self::logs($record)->max('id'),
            'fields' => array_map(self::hash(...), self::fields($livewire, $path)),
        ]);
    }

    /**
     * @param  callable(list<string>): void  $refresh  reloads the given fields from the record
     *
     * @throws Halt when the record has changed in the meantime
     */
    public static function check(Model $record, Component $livewire, string $path, callable $refresh): void
    {
        $lock = data_get($livewire, "{$path}.".self::KEY);

        // The form's state comes from the browser, so the lock may be missing or damaged: then everything counts as new.
        $version = is_int($lock['version'] ?? null) ? $lock['version'] : 0;
        $original = is_array($lock['fields'] ?? null) ? $lock['fields'] : [];

        $logs = self::logs($record)->where('id', '>', $version)->orderBy('id')->get();
        $current = self::fields($livewire, $path);
        $changes = $logs->map(fn (AuditLog $log): array => array_values(array_filter(self::fieldsOf($log, $record), fn (string $field): bool => array_key_exists($field, $current))));

        // A change of something that is not on this form, for example of the order, takes nothing away from anyone.
        if ($changes->flatten()->isEmpty() && $logs->whereIn('event', ['deleted', 'force_deleted'])->where('subject_type', $record->getTable())->isEmpty()) {
            return;
        }

        // The record was loaded at the start of the request and may have aged while waiting for the write lock.
        $record->refresh();

        if (method_exists($record, 'trashed') && $record->trashed()) {
            self::notify(__('This item has been moved to the trash in the meantime, so it cannot be saved'), self::describe($logs, $record));

            throw new Halt;
        }

        $relevant = $logs->filter(fn (AuditLog $log, int $index): bool => $changes[$index] !== [])->values();
        [$touched, $untouched] = $changes->flatten()->unique()->partition(fn (string $field): bool => self::hash($current[$field]) !== ($original[$field] ?? null));

        if ($untouched->contains('units')) {
            // Filament only loads a field that comes from a relationship when it is empty.
            data_set($livewire, "{$path}.units", null);
        }

        $refresh($untouched->values()->all());

        // A field changed by both stays the user's at the next conflict too.
        data_set($livewire, "{$path}.".self::KEY, [
            'version' => $logs->last()->id,
            'fields' => [...array_map(self::hash(...), self::fields($livewire, $path)), ...array_diff_key($original, $untouched->flip()->all())],
        ]);

        self::notify(__('Someone else has changed it in the meantime, so it is not saved yet'), [
            ...self::describe($relevant, $record),
            $touched->isEmpty() ? null : __('You changed this too, and yours will be kept: :fields.', ['fields' => $touched->map(self::fieldName(...))->unique()->implode(', ')]),
            __('What you typed is still here; the fields you did not touch have been refreshed. Check it and save again.'),
        ]);

        throw new Halt;
    }

    /**
     * The log of the record and of its parts, which are edited on the same form: assignments to units, badges of a link,
     * networks of a unit.
     *
     * @return Builder<AuditLog>
     */
    private static function logs(Model $record): Builder
    {
        return AuditLog::query()
            ->whereIn('event', ['created', 'updated', 'deleted', 'restored', 'force_deleted'])
            ->where(function (Builder $query) use ($record): void {
                $query->where(fn (Builder $query) => $query->where('subject_type', $record->getTable())->where('subject_id', $record->getKey()));

                foreach (['assignments', 'badges', 'networks'] as $part) {
                    if (method_exists($record, $part)) {
                        self::orPart($query, $record->{$part}(), [$record->getKey()]);
                    }
                }

                if (method_exists($record, 'badges')) {
                    self::orPart($query, (new Badge)->assignments(), $record->badges()->withoutGlobalScopes()->pluck('id')->all());
                }
            });
    }

    /**
     * @param  Builder<AuditLog>  $query
     * @param  list<int>  $owners
     */
    private static function orPart(Builder $query, HasMany $relation, array $owners): void
    {
        $key = $relation->getForeignKeyName();
        $part = $relation->getRelated();

        // A removed part only exists in the log, so that has to tell whose it was. The log of a changed one does not.
        $query->orWhere(fn (Builder $query) => $query->where('subject_type', $part->getTable())
            ->where(fn (Builder $query) => $query
                ->whereIn('subject_id', $part->newQueryWithoutScopes()->whereIn($key, $owners)->pluck('id'))
                ->orWhereIn(DB::raw("coalesce(json_extract(changes, '$.{$key}.new'), json_extract(changes, '$.{$key}.old'))"), $owners)));
    }

    private static function isPart(AuditLog $log, Model $record): bool
    {
        return $log->subject_type !== $record->getTable();
    }

    /**
     * Which fields of the form show what has changed.
     *
     * @return list<string>
     */
    private static function fieldsOf(AuditLog $log, Model $record): array
    {
        $changes = $log->getAttributeValue('changes') ?? [];

        if (! self::isPart($log, $record)) {
            return array_keys($changes);
        }

        if (in_array($log->subject_type, ['badges', 'badge_unit'], true) && ! $record instanceof Badge) {
            return ['badges'];
        }

        if ($log->subject_type === 'unit_networks') {
            return ['networks'];
        }

        // @phpstan-ignore method.notFound (only records with assignments have such a log)
        $unit = $changes['unit_id']['new'] ?? $changes['unit_id']['old'] ?? $record->assignments()->whereKey($log->subject_id)->value('unit_id');
        $values = array_map(fn (string $field): string => "own.{$unit}.{$field}", array_values(array_intersect(['url', 'note'], array_keys($changes))));

        return $log->event === 'updated' ? $values : ['units', ...$values];
    }

    /**
     * Who, when, what. The name is shown to admins only: an editor gets no data about other users.
     *
     * @param  Collection<int, AuditLog>  $logs
     * @return list<string>
     */
    private static function describe(Collection $logs, Model $record): array
    {
        return $logs
            ->groupBy(fn (AuditLog $log): string => match (true) {
                $log->user_id !== null && $log->user_id === auth()->id() => __('You, in another window'),
                (bool) auth()->user()?->isAdmin() => $log->who(),
                default => __('Another user'),
            })
            ->map(function (Collection $logs, string $who) use ($record): string {
                $lines = $logs->flatMap(fn (AuditLog $log): array => match (true) {
                    self::isPart($log, $record) => [self::describePart($log)],
                    in_array($log->event, ['deleted', 'restored'], true) => [Labels::events()[$log->event]],
                    default => $log->changeLines(),
                });

                return "{$who}, {$logs->last()->localTime()}: ".Str::limit($lines->unique()->implode('; '), 500);
            })
            ->values()->all();
    }

    private static function describePart(AuditLog $log): string
    {
        $name = Labels::table($log->subject_type).': ';
        $sign = match ($log->event) {
            'created', 'restored' => '+',
            'deleted', 'force_deleted' => '−',
            default => '',
        };

        // What was given besides the assignment itself, for example the unit's own address.
        $lines = array_diff_key($log->getAttributeValue('changes') ?? [], array_flip(['link_id', 'unit_id', 'badge_id', 'cidr', 'is_shared', 'sort_order']));

        return $name.$sign.Str::after((string) $log->subject_label, ' – ')
            .($lines && $log->event !== 'force_deleted' ? ' ('.implode(', ', (clone $log)->setAttribute('changes', $lines)->changeLines()).')' : '');
    }

    /**
     * The state of every field. A unit's own values count one by one, because each unit may have another editor.
     *
     * @return array<string, mixed>
     */
    private static function fields(Component $livewire, string $path): array
    {
        $state = array_diff_key(data_get($livewire, $path) ?? [], [self::KEY => true]);

        return array_diff_key($state, ['own' => true]) + (is_array($state['own'] ?? null) ? Arr::dot($state['own'], 'own.') : []);
    }

    /**
     * A unit's own value with the name of the unit, because there may be many of them on the form.
     */
    private static function fieldName(string $field): string
    {
        [$name, $unit, $own] = [...explode('.', $field, 3), null, null];

        return $own === null ? Labels::field($name) : Unit::withTrashed()->find($unit)?->name.': '.Labels::field($own);
    }

    /**
     * On the way through the browser a number may become a text, and nothing may become an empty text.
     */
    private static function hash(mixed $value): string
    {
        return hash('xxh32', (string) json_encode(self::plain($value)));
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            blank($value) => '',
            is_scalar($value) => (string) $value,
            is_array($value) && array_is_list($value) => collect($value)->map(self::plain(...))->sort()->values()->all(),
            is_array($value) => array_map(self::plain(...), $value),
            default => $value,
        };
    }

    /**
     * @param  list<?string>  $lines
     */
    private static function notify(string $title, array $lines): void
    {
        Notification::make()->warning()->persistent()->title($title)
            ->body(new HtmlString(implode('<br>', array_map(e(...), array_filter($lines)))))
            ->send();
    }
}
