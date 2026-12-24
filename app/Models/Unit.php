<?php

namespace App\Models;

use App\Exceptions\RuleViolation;
use App\Models\Assignments\UserUnit;
use App\Models\Concerns\Sortable;
use App\Policies\RecordPolicy;
use App\Support\Network;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A department, team or household with its own page.
 *
 * @property int $id
 * @property string $name
 * @property ?string $short_name
 * @property string $slug
 * @property bool $download_enabled
 * @property ?string $icon where a unit is chosen
 * @property ?string $description next to the icon
 * @property int $sort_order
 */
#[UsePolicy(RecordPolicy::class)]
class Unit extends Record
{
    use Sortable;

    /** Addresses the program itself uses. */
    private const RESERVED_SLUGS = ['admin', 'up', 'livewire', 'css', 'js', 'fonts', 'img', 'storage', 'index'];

    protected $attributes = ['download_enabled' => true];

    public function networks(): HasMany
    {
        return $this->hasMany(UnitNetwork::class);
    }

    public function editors(): HasMany
    {
        return $this->hasMany(UserUnit::class);
    }

    /**
     * The unit whose network the address belongs to. If several match, the narrowest network wins.
     */
    public static function forAddress(string $address): ?self
    {
        return UnitNetwork::query()->whereHas('unit')->with('unit')->get()
            ->filter(fn (UnitNetwork $network): bool => Network::parse($network->cidr)?->contains($address) ?? false)
            ->sortByDesc(fn (UnitNetwork $network): int => Network::parse($network->cidr)->prefix)
            ->first()?->unit;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:32'],
            'slug' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'not_in:'.implode(',', self::RESERVED_SLUGS)],
            'download_enabled' => ['boolean'],
            'icon' => self::ICON,
            'description' => ['nullable', 'string', 'max:120'],
        ];
    }

    protected function check(): void
    {
        $other = self::withTrashed()->where('slug', $this->slug)->whereKeyNot($this->getKey())->first();

        if ($other) {
            throw new RuleViolation($other->trashed()
                ? __('The address part ":slug" already belongs to ":unit", which is in the trash.', ['slug' => $this->slug, 'unit' => $other->name])
                : __('The address part ":slug" already belongs to ":unit".', ['slug' => $this->slug, 'unit' => $other->name]));
        }
    }

    /**
     * Contents assigned to the unit are not its parts: they have to be moved before it is deleted for good.
     */
    protected function parts(): array
    {
        return ['networks', 'editors'];
    }

    protected function canBeTrashedWhileInUse(): bool
    {
        return true;
    }

    protected function casts(): array
    {
        return ['download_enabled' => 'boolean', 'sort_order' => 'integer'];
    }
}
