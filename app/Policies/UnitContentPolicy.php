<?php

namespace App\Policies;

use App\Models\UnitContent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * An editor may write what only their own units see. Anything another unit sees too is up to the admin.
 */
class UnitContentPolicy extends RecordPolicy
{
    public function create(User $user, ?Model $record = null): bool
    {
        return $user->isAdmin()
            || ($user->unitIds() !== [] && ! $record?->getAttribute('is_shared'));
    }

    public function update(User $user, Model $record): bool
    {
        // Both as it was and as it is about to be: an editor cannot make it shared either.
        return $user->isAdmin()
            || ($record instanceof UnitContent && $record->belongsOnlyTo($user) && ! $record->is_shared);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->update($user, $record);
    }

    public function restore(User $user, Model $record): bool
    {
        return $this->update($user, $record);
    }

    public function restoreAny(User $user): bool
    {
        return true;
    }

    /**
     * An editor may put the own content in order. Its place is a value like any other, so each record is checked too.
     */
    public function reorder(User $user): bool
    {
        return $user->isAdmin() || $user->unitIds() !== [];
    }
}
