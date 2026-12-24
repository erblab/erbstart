<?php

namespace App\Models\Concerns;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\StartPage\Publisher;
use App\Support\Labels;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * The common rules of every record: who may write it, whether its values are valid, an automatic log entry in the same
 * transaction, protection of records that others still refer to, and publishing the start page after the change.
 *
 * They only hold for changes made through the model. Model::query()->update(), insert() and saveQuietly() bypass them,
 * so they must not be used for changing data.
 */
trait Tracked
{
    /** Technical fields; a change in them is not worth a log entry. */
    private const UNTRACKED = ['id', 'created_at', 'updated_at', 'remember_token'];

    protected static function bootTracked(): void
    {
        // Empty text and no value are the same thing, otherwise the log would show changes that never happened.
        static::saving(function (self $record): void {
            foreach ($record->attributes as $key => $value) {
                if ($value === '') {
                    $record->attributes[$key] = null;
                }
            }
        });

        static::creating(function (self $record): void {
            $record->authorizeWrite('create');
            $record->validate();
        });

        static::updating(function (self $record): void {
            if ($record->isBeingRestored()) {
                $record->authorizeWrite('restore');
            } elseif ($record->trackedChanges() !== []) {
                $record->authorizeWrite('update');
                $record->validate();
            }
        });

        static::deleting(function (self $record): void {
            try {
                $record->authorizeWrite($record->isPermanentDelete() && $record->hasTrash() ? 'forceDelete' : 'delete');
                $record->guardReferences();
            } catch (Throwable $exception) {
                // Without this a later plain delete() of the same instance would also be permanent.
                if (property_exists($record, 'forceDeleting')) {
                    $record->forceDeleting = false;
                }

                throw $exception;
            }
        });

        static::created(fn (self $record) => $record->audit('created', $record->snapshot('new')));

        static::updated(function (self $record): void {
            $changes = $record->trackedChanges();

            if ($record->isBeingRestored()) {
                $record->audit('restored', Arr::except($changes, 'deleted_at'));
            } elseif ($changes !== []) {
                $record->audit('updated', $changes);
            }
        });

        static::deleted(fn (self $record) => $record->isPermanentDelete()
            ? $record->audit('force_deleted', $record->snapshot('old'))
            : $record->audit('deleted'));
    }

    public function save(array $options = []): bool
    {
        return $this->getConnection()->transaction(fn (): bool => parent::save($options));
    }

    public function delete(): bool|int|null
    {
        return $this->getConnection()->transaction(fn () => parent::delete());
    }

    /**
     * The name of the record as the log shows it.
     */
    public function recordLabel(): string
    {
        return (string) $this->getAttribute('name');
    }

    /**
     * Validation rules by field. They apply to every way of saving; forms can reuse them.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * The record's own parts (relation names). The trash leaves them alone, a permanent delete takes them along.
     * Any other reference to the record prevents deleting it.
     *
     * @return list<string>
     */
    protected function parts(): array
    {
        return [];
    }

    /**
     * Whether the record can go to the trash while others refer to it. They stay as they are until it is restored.
     */
    protected function canBeTrashedWhileInUse(): bool
    {
        return false;
    }

    /**
     * The name of the referred record, even if it is already in the trash.
     */
    protected function labelOf(string $foreignKey, mixed $id = null): ?string
    {
        $id ??= $this->getAttribute($foreignKey);

        if ($id === null) {
            return null;
        }

        return $this->{Str::camel(Str::beforeLast($foreignKey, '_id'))}()
            ->getRelated()->newQueryWithoutScopes()->find($id)?->recordLabel() ?? "#{$id}";
    }

    private function authorizeWrite(string $ability): void
    {
        // The command line and whatever happens before the login run without a user.
        if (auth()->check()) {
            Gate::authorize($ability, $this);
        }
    }

    private function validate(): void
    {
        $rules = $this->rules();
        $validator = Validator::make(Arr::only($this->getAttributes(), array_keys($rules)), $rules, attributes: Arr::map($rules, fn (array $rule, string $field): string => Labels::field($field)));

        if ($validator->fails()) {
            throw new RuleViolation($validator->errors()->first());
        }

        $this->check();
    }

    /**
     * Rules that need more than the values themselves. Throws a RuleViolation.
     */
    protected function check(): void {}

    private function hasTrash(): bool
    {
        return method_exists($this, 'isForceDeleting');
    }

    private function isPermanentDelete(): bool
    {
        return ! method_exists($this, 'isForceDeleting') || $this->isForceDeleting();
    }

    private function isBeingRestored(): bool
    {
        return $this->getRawOriginal('deleted_at') !== null && $this->getAttribute('deleted_at') === null;
    }

    private function guardReferences(): void
    {
        if (! $this->isPermanentDelete() && $this->canBeTrashedWhileInUse()) {
            return;
        }

        $parts = [];

        foreach ($this->parts() as $name) {
            /** @var HasMany $relation */
            $relation = $this->{$name}();
            $parts[] = $relation->getRelated()->getTable().'.'.$relation->getForeignKeyName();

            if ($this->isPermanentDelete()) {
                $relation->withoutGlobalScopes()->get()->each(fn ($part) => method_exists($part, 'isForceDeleting') ? $part->forceDelete() : $part->delete());
            }
        }

        $blocking = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $foreign) {
                $column = $foreign['columns'][0];

                if ($foreign['foreign_table'] !== $this->getTable() || in_array("{$table}.{$column}", $parts, true)) {
                    continue;
                }

                $query = DB::table($table)->where($column, $this->getKey());

                if ($count = $query->count()) {
                    // Whatever is in the trash is not on the lists, so say where to look for it.
                    $trashed = Schema::hasColumn($table, 'deleted_at') ? $query->whereNotNull('deleted_at')->count() : 0;
                    // An assignment to a unit tells little by itself: what is assigned has to be moved.
                    $what = str_ends_with($table, '_unit') ? Str::plural(Str::beforeLast($table, '_unit')) : $table;
                    $blocking[] = Labels::table($what).": {$count}".($trashed ? ' ('.__('in the trash: :count', ['count' => $trashed]).')' : '');
                }
            }
        }

        if ($blocking !== []) {
            throw new RuleViolation(__('":name" cannot be deleted because other items still belong to it (:items). Move them elsewhere first.', [
                'name' => $this->recordLabel(),
                'items' => implode(', ', array_unique($blocking)),
            ]));
        }
    }

    /**
     * Whether a change of the record can change the start page.
     */
    protected function isOnStartPage(): bool
    {
        return true;
    }

    /**
     * What follows every real change: a log entry, and new pages for the visitors.
     *
     * @param  array<string, array<string, mixed>>  $changes
     */
    private function audit(string $event, array $changes = []): void
    {
        AuditLog::record($event, $this, $changes);

        if ($this->isOnStartPage()) {
            app(Publisher::class)->afterSave();
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function trackedChanges(): array
    {
        $changes = [];

        foreach (array_diff(array_keys($this->getDirty()), self::UNTRACKED) as $field) {
            $changes[$field] = $this->describeChange($field, [
                'old' => $this->getRawOriginal($field),
                'new' => $this->attributes[$field],
            ]);
        }

        return $changes;
    }

    /**
     * Every filled field: as "new" when added, as "old" when deleted for good.
     *
     * @return array<string, array<string, mixed>>
     */
    private function snapshot(string $side): array
    {
        $changes = [];

        foreach (array_diff_key($this->attributes, array_flip(self::UNTRACKED)) as $field => $value) {
            if ($value !== null) {
                $changes[$field] = $this->describeChange($field, [$side => $value]);
            }
        }

        return $changes;
    }

    /**
     * How the log shows a value that is too long for it.
     */
    protected function loggedValue(string $field, mixed $value): mixed
    {
        return $value;
    }

    /**
     * Secret values never get into the log, only the fact that they changed.
     *
     * @param  array<string, mixed>  $values  raw values as "old" and/or "new"
     * @return array<string, mixed>
     */
    private function describeChange(string $field, array $values): array
    {
        if (in_array($field, $this->getHidden(), true) || $this->hasCast($field, ['hashed', 'encrypted'])) {
            return ['secret' => true];
        }

        $change = [];

        foreach ($values as $side => $value) {
            $change[$side] = $value !== null && $this->hasCast($field, 'boolean') ? (bool) $value : $this->loggedValue($field, $value);

            // The name has to be kept too: the referred record may be renamed or deleted later.
            if ($value !== null && Str::endsWith($field, '_id')) {
                $change["{$side}_text"] = $this->labelOf($field, $value);
            }
        }

        return $change;
    }
}
