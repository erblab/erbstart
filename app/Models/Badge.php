<?php

namespace App\Models;

use App\Models\Assignments\BadgeUnit;
use App\Models\Concerns\Sortable;
use App\Policies\BadgePolicy;
use App\Rules\WebAddress;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/**
 * A small extra link next to a link. "Shared" means: visible wherever its link is.
 *
 * @property int $id
 * @property int $link_id
 * @property string $label
 * @property ?string $url
 * @property ?string $hint
 * @property bool $is_shared
 * @property int $sort_order
 */
#[UsePolicy(BadgePolicy::class)]
class Badge extends UnitContent
{
    use Sortable;

    protected $attributes = ['is_shared' => false];

    public static function assignmentClass(): string
    {
        return BadgeUnit::class;
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(Link::class);
    }

    public function recordLabel(): string
    {
        return $this->labelOf('link_id').' – '.$this->label;
    }

    /**
     * Whoever may write its link may write the badge too, because nobody else can see it. When it is being moved, both
     * links count.
     */
    public function belongsOnlyTo(User $user): bool
    {
        $links = Link::withTrashed()->findMany(array_filter([$this->getRawOriginal('link_id'), $this->link_id]));

        return $links->isNotEmpty() && $links->every(fn (Link $link): bool => $link->belongsOnlyTo($user));
    }

    public function rules(): array
    {
        return [
            'link_id' => ['required', Rule::exists('links', 'id')->withoutTrashed()],
            'label' => ['required', 'string', 'max:255'],
            'url' => ['nullable', 'string', 'max:2048', new WebAddress],
            'hint' => ['nullable', 'string', 'max:255'],
            'is_shared' => ['boolean'],
        ];
    }

    protected function casts(): array
    {
        return ['is_shared' => 'boolean', 'sort_order' => 'integer'];
    }
}
