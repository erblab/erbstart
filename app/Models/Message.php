<?php

namespace App\Models;

use App\Enums\Severity;
use App\Models\Assignments\MessageUnit;
use App\Policies\UnitContentPolicy;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * A notice at the top of the page. Its days are plain dates, stored as YYYY-MM-DD, without any time zone.
 *
 * @property int $id
 * @property string $title
 * @property ?string $body
 * @property Severity $severity
 * @property ?string $starts_on
 * @property ?string $ends_on
 * @property bool $is_active
 * @property bool $is_shared
 */
#[UsePolicy(UnitContentPolicy::class)]
class Message extends UnitContent
{
    protected $attributes = ['severity' => Severity::Info->value, 'is_active' => true, 'is_shared' => false];

    public static function assignmentClass(): string
    {
        return MessageUnit::class;
    }

    public function recordLabel(): string
    {
        return $this->title;
    }

    /**
     * Messages to show at the given moment: from 0:00 of the first day to the end of the last one, in the local time zone.
     */
    public function scopeCurrent(Builder $query, ?CarbonInterface $at = null): void
    {
        $today = ($at ?? now())->toImmutable()->setTimezone(config('app.display_timezone'))->format('Y-m-d');

        $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:5000'],
            'severity' => ['required', Rule::enum(Severity::class)],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', ...($this->starts_on ? ['after_or_equal:starts_on'] : [])],
            'is_active' => ['boolean'],
            'is_shared' => ['boolean'],
        ];
    }

    protected function casts(): array
    {
        return ['severity' => Severity::class, 'is_active' => 'boolean', 'is_shared' => 'boolean'];
    }
}
