<?php

namespace App\Policies;

use App\Models\User;

/**
 * Not even readable for editors: networks, settings and who may edit which unit.
 */
class AdminOnlyPolicy extends RecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
