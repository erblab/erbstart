<?php

namespace App\Models;

use App\Models\Assignments\UnitAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Content that is either shared by every unit or belongs to certain units.
 *
 * @property int $id
 * @property bool $is_shared
 */
abstract class UnitContent extends Record
{
    /**
     * @return class-string<UnitAssignment>
     */
    abstract public static function assignmentClass(): string;

    /**
     * @return BelongsToMany<Unit, $this, UnitAssignment>
     */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class)->using(static::assignmentClass());
    }

    /**
     * @return HasMany<UnitAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(static::assignmentClass());
    }

    /**
     * What the visitors of the unit see.
     */
    public function scopeVisibleIn(Builder $query, Unit $unit): void
    {
        $this->scopeVisibleInAny($query, [$unit->getKey()]);
    }

    /**
     * @param  list<int>  $units  ids
     */
    public function scopeVisibleInAny(Builder $query, array $units): void
    {
        $query->where(fn (Builder $query) => $query
            ->where($this->qualifyColumn('is_shared'), true)
            ->orWhereHas('assignments', fn (Builder $query) => $query->whereIn('unit_id', $units)));
    }

    /**
     * The same question as belongsOnlyTo(), for a list.
     */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $units = $user->unitIds();

        $query->where($this->qualifyColumn('is_shared'), false)
            ->whereHas('assignments', fn (Builder $query) => $query->whereIn('unit_id', $units))
            ->whereDoesntHave('assignments', fn (Builder $query) => $query->whereNotIn('unit_id', $units));
    }

    /**
     * Whether nobody but the user's own units see the item. Always asks the database, because the instance may be stale.
     * Units in the trash count too: the item comes back with them.
     */
    public function belongsOnlyTo(User $user): bool
    {
        $units = $this->assignments()->pluck('unit_id');

        return $units->isNotEmpty()
            && $units->diff($user->unitIds())->isEmpty()
            && ! DB::table($this->getTable())->where('id', $this->getKey())->value('is_shared');
    }

    /**
     * @return list<string>
     */
    protected function parts(): array
    {
        return ['assignments'];
    }
}
