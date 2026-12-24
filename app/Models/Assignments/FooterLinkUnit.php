<?php

namespace App\Models\Assignments;

use App\Models\FooterLink;
use App\Policies\UnitAssignmentPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(UnitAssignmentPolicy::class)]
class FooterLinkUnit extends UnitAssignment
{
    public function footerLink(): BelongsTo
    {
        return $this->belongsTo(FooterLink::class);
    }
}
