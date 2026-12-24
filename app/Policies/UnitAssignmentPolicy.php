<?php

namespace App\Policies;

use App\Models\Assignments\UnitAssignment;
use App\Models\UnitContent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Assigning content to a unit. An editor may only assign their own content, and only to their own units.
 */
class UnitAssignmentPolicy extends RecordPolicy
{
    public function create(User $user, ?Model $record = null): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $record instanceof UnitAssignment && $this->isOwnUnit($user, $record)
            && ($this->isJustBeingCreated($record) || $this->isOwnContent($user, $record));
    }

    public function update(User $user, Model $record): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->isAdmin()
            || ($record instanceof UnitAssignment && $this->isOwnUnit($user, $record) && $this->isOwnContent($user, $record));
    }

    protected function isOwnUnit(User $user, UnitAssignment $record): bool
    {
        return in_array($record->unit_id, $user->unitIds(), false);
    }

    protected function isOwnContent(User $user, UnitAssignment $record): bool
    {
        $owner = $record->owner();

        return $owner instanceof UnitContent && $owner->belongsOnlyTo($user);
    }

    /**
     * New content gets its first unit right after it is saved. Something that has been left without a unit does not
     * count: that is for the admin.
     */
    private function isJustBeingCreated(UnitAssignment $record): bool
    {
        $owner = $record->owner();

        return $owner instanceof UnitContent && $owner->wasRecentlyCreated && ! $owner->is_shared;
    }
}
