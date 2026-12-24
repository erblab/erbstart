<?php

namespace App\Models\Assignments;

use App\Models\QuickLink;
use App\Policies\UnitAssignmentPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(UnitAssignmentPolicy::class)]
class QuickLinkUnit extends UnitAssignment
{
    public function quickLink(): BelongsTo
    {
        return $this->belongsTo(QuickLink::class);
    }
}
