<?php

namespace App\Models;

use App\Exceptions\RuleViolation;
use App\Models\Concerns\Tracked;
use App\Policies\AdminOnlyPolicy;
use App\Support\Network;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A network of a unit. Has no trash of its own: it is part of the unit.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $cidr
 * @property-read Unit $unit
 */
#[Unguarded]
#[UsePolicy(AdminOnlyPolicy::class)]
class UnitNetwork extends Model
{
    use Tracked;

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function recordLabel(): string
    {
        return "{$this->labelOf('unit_id')} – {$this->cidr}";
    }

    /**
     * One spelling for one network, so that the same one cannot be saved twice. What cannot be read stays as it is.
     */
    protected function cidr(): Attribute
    {
        return Attribute::set(fn (?string $value): string => (string) (Network::parse((string) $value) ?? $value));
    }

    protected function check(): void
    {
        if (! Network::parse((string) $this->cidr)) {
            throw new RuleViolation(__('":network" is not a valid network. Example: 192.0.2.0/24', ['network' => $this->cidr]));
        }

        $other = self::query()->where('cidr', $this->cidr)->whereKeyNot($this->getKey())->first();

        if ($other) {
            throw new RuleViolation(__('The network :network already belongs to ":unit".', ['network' => $this->cidr, 'unit' => $other->labelOf('unit_id')]));
        }
    }
}
