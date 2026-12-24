<?php

namespace App\Policies;

use App\Models\Badge;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A badge is part of its link: whoever may write the link may write its badges, and nobody else.
 */
class BadgePolicy extends UnitContentPolicy
{
    public function create(User $user, ?Model $record = null): bool
    {
        return $record instanceof Badge ? $this->update($user, $record) : parent::create($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $user->isAdmin() || ($record instanceof Badge && $record->belongsOnlyTo($user));
    }
}
