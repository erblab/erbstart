<?php

namespace App\Models;

use App\Models\Concerns\Sortable;
use App\Policies\RecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A card on the start page. It can only be deleted when no link is left in it.
 *
 * @property int $id
 * @property string $title
 * @property ?string $icon
 * @property int $column
 * @property int $sort_order
 */
#[UsePolicy(RecordPolicy::class)]
class Category extends Record
{
    use Sortable;

    protected $attributes = ['column' => 1];

    /**
     * @return HasMany<Link, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(Link::class);
    }

    public function recordLabel(): string
    {
        return $this->title;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'icon' => self::ICON,
            'column' => ['required', 'integer', 'between:1,5'],
        ];
    }

    protected function casts(): array
    {
        return ['column' => 'integer', 'sort_order' => 'integer'];
    }
}
