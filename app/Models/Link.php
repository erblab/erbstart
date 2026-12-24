<?php

namespace App\Models;

use App\Models\Assignments\LinkUnit;
use App\Models\Concerns\Sortable;
use App\Policies\UnitContentPolicy;
use App\Rules\SafeLinks;
use App\Rules\WebAddress;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;

/**
 * A link on a card. The address may be missing: then only the name, the note and the badges are shown.
 *
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property ?string $label
 * @property ?string $url
 * @property ?string $help_url
 * @property ?string $help_text
 * @property ?string $note
 * @property bool $is_highlighted
 * @property bool $is_shared
 * @property int $sort_order
 */
#[UsePolicy(UnitContentPolicy::class)]
class Link extends UnitContent
{
    use Sortable;

    protected $attributes = ['is_highlighted' => false, 'is_shared' => false];

    public static function assignmentClass(): string
    {
        return LinkUnit::class;
    }

    public function units(): BelongsToMany
    {
        return parent::units()->withPivot(['url', 'note']);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<Badge, $this>
     */
    public function badges(): HasMany
    {
        return $this->hasMany(Badge::class);
    }

    /**
     * The address in the given unit: its own if it has one, otherwise the common one.
     */
    public function urlFor(Unit $unit): ?string
    {
        return $this->assignments->firstWhere('unit_id', $unit->getKey())->url ?? $this->url;
    }

    public function noteFor(Unit $unit): ?string
    {
        return $this->assignments->firstWhere('unit_id', $unit->getKey())->note ?? $this->note;
    }

    /**
     * The help link can also be a person to write to or to call.
     *
     * @return array{string, string} what it does, and the Bootstrap icon of it
     */
    public function helpKind(): array
    {
        return match (strtolower((string) strstr((string) $this->help_url, ':', true))) {
            'mailto' => [__('Send an e-mail'), 'envelope'],
            'tel', 'sip' => [__('Call'), 'telephone'],
            'ftp', 'ftps' => [__('Open the folder'), 'folder'],
            default => [__('Help'), 'question-lg'],
        };
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', Rule::exists('categories', 'id')->withoutTrashed()],
            'name' => ['required', 'string', 'max:255'],
            'label' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'string', 'max:2048', new WebAddress],
            'help_url' => ['nullable', 'string', 'max:2048', new WebAddress],
            'help_text' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000', new SafeLinks],
            'is_highlighted' => ['boolean'],
            'is_shared' => ['boolean'],
        ];
    }

    protected function parts(): array
    {
        return ['assignments', 'badges'];
    }

    protected function casts(): array
    {
        return ['is_highlighted' => 'boolean', 'is_shared' => 'boolean', 'sort_order' => 'integer'];
    }
}
