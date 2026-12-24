<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UserPolicy extends AdminOnlyPolicy
{
    /**
     * Everyone may change their own password and the language of their own screens, but nothing else along with it.
     */
    public function update(User $user, Model $record): bool
    {
        return parent::update($user, $record)
            || ($user->is($record) && array_diff(array_keys($record->getDirty()), ['password', 'locale', 'remember_token', 'updated_at']) === [] && $record->isDirty(['password', 'locale']));
    }
}
