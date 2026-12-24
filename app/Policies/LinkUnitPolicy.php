<?php

namespace App\Policies;

use App\Models\Assignments\LinkUnit;
use App\Models\Link;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * For a link that others see too, an editor may still give the own unit's note, and nothing more. The address is up to
 * the admin there: a wrong one would lead every computer of the unit to the wrong place.
 */
class LinkUnitPolicy extends UnitAssignmentPolicy
{
    public function create(User $user, ?Model $record = null): bool
    {
        // On a shared link the row does not change who sees it, it only holds the unit's own address and note.
        return parent::create($user, $record)
            || ($record instanceof LinkUnit && $this->isOwnUnit($user, $record) && $this->isOnSharedLink($record) && blank($record->url));
    }

    public function update(User $user, Model $record): bool
    {
        return $user->isAdmin()
            || ($record instanceof LinkUnit && $this->isOwnUnit($user, $record)
                && array_diff(array_keys($record->getDirty()), $this->isOwnContent($user, $record) ? ['url', 'note'] : ['note']) === []);
    }

    public function delete(User $user, Model $record): bool
    {
        return parent::delete($user, $record)
            || ($record instanceof LinkUnit && $this->isOwnUnit($user, $record) && $this->isOnSharedLink($record) && blank($record->getOriginal('url')));
    }

    private function isOnSharedLink(LinkUnit $record): bool
    {
        return (bool) Link::withTrashed()->whereKey($record->getAttribute('link_id'))->value('is_shared');
    }
}
