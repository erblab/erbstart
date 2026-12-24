<?php

namespace App\Models\Assignments;

use App\Models\User;
use App\Policies\AdminOnlyPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(AdminOnlyPolicy::class)]
class UserUnit extends UnitAssignment
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function isOnStartPage(): bool
    {
        return false;
    }
}
