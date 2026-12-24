<?php

namespace App\Models\Assignments;

use App\Models\Badge;
use App\Policies\UnitAssignmentPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(UnitAssignmentPolicy::class)]
class BadgeUnit extends UnitAssignment
{
    public function badge(): BelongsTo
    {
        return $this->belongsTo(Badge::class);
    }
}
