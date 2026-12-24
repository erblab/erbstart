<?php

namespace App\Models;

use App\Models\Assignments\QuickLinkUnit;
use App\Models\Concerns\Sortable;
use App\Policies\UnitContentPolicy;
use App\Rules\WebAddress;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;

/**
 * A highlighted button at the top of the page.
 *
 * @property int $id
 * @property string $label
 * @property string $url
 * @property ?string $icon
 * @property bool $is_shared
 * @property int $sort_order
 */
#[UsePolicy(UnitContentPolicy::class)]
class QuickLink extends UnitContent
{
    use Sortable;

    protected $attributes = ['is_shared' => false];

    public static function assignmentClass(): string
    {
        return QuickLinkUnit::class;
    }

    public function recordLabel(): string
    {
        return $this->label;
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', 'max:2048', new WebAddress],
            'icon' => self::ICON,
            'is_shared' => ['boolean'],
        ];
    }

    protected function casts(): array
    {
        return ['is_shared' => 'boolean', 'sort_order' => 'integer'];
    }
}
