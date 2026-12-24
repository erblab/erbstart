<?php

namespace App\Models\Assignments;

use App\Models\Message;
use App\Policies\UnitAssignmentPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(UnitAssignmentPolicy::class)]
class MessageUnit extends UnitAssignment
{
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
