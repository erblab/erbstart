<?php

namespace App\Models\Assignments;

use App\Models\Link;
use App\Policies\LinkUnitPolicy;
use App\Rules\SafeLinks;
use App\Rules\WebAddress;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A link in a unit. The unit can have its own address and note; empty means the common one.
 * On a shared link the row only exists for these.
 *
 * @property ?string $url
 * @property ?string $note
 */
#[UsePolicy(LinkUnitPolicy::class)]
class LinkUnit extends UnitAssignment
{
    public function link(): BelongsTo
    {
        return $this->belongsTo(Link::class);
    }

    public function rules(): array
    {
        return [
            'url' => ['nullable', 'string', 'max:2048', new WebAddress],
            'note' => ['nullable', 'string', 'max:2000', new SafeLinks],
        ];
    }
}
