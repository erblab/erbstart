<?php

namespace App\Models;

use App\Enums\ColorScheme;
use App\Enums\Font;
use App\Enums\Role;
use App\Enums\Severity;
use App\Policies\AuditLogPolicy;
use App\Support\Labels;
use App\Support\Languages;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The log of changes. It can only grow: the database itself refuses to change or delete its rows.
 *
 * @property int $id
 * @property Carbon $created_at
 * @property string $event
 * @property ?int $user_id
 * @property ?string $user_name
 * @property string $source
 * @property ?string $ip_address
 * @property ?string $subject_type
 * @property ?int $subject_id
 * @property ?string $subject_label
 */
#[Unguarded]
#[UsePolicy(AuditLogPolicy::class)]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * @param  array<string, array<string, mixed>>  $changes
     */
    public static function record(string $event, ?Model $subject, array $changes = [], ?Authenticatable $user = null): self
    {
        $user ??= auth()->user();
        $isCommand = app()->runningInConsole() && ! app()->runningUnitTests();

        return self::create([
            'event' => $event,
            'user_id' => $user?->getAuthIdentifier(),
            'user_name' => $user instanceof User ? $user->recordLabel() : null,
            // Only the name of the command: its parameters could hold a secret.
            'source' => $isCommand ? 'command:'.($_SERVER['argv'][1] ?? '?') : 'web',
            'ip_address' => $isCommand ? null : request()->ip(),
            'user_agent' => $isCommand ? null : Str::limit((string) request()->userAgent(), 250),
            'subject_type' => $subject?->getTable(),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject && method_exists($subject, 'recordLabel') ? Str::limit($subject->recordLabel(), 250) : null,
            'changes' => $changes ?: null,
        ]);
    }

    /**
     * Who has done it: the user, or without one the command or the browser.
     */
    public function who(): string
    {
        return $this->user_name ?? (preg_match('/^command: ?(.+)$/', $this->source, $command) ? __('Command: :name', ['name' => $command[1]]) : __('Browser'));
    }

    /**
     * Local time with the abbreviation of the time zone: this tells apart the two equal hours of the autumn clock change.
     */
    public function localTime(): string
    {
        return $this->created_at->copy()->setTimezone(config('app.display_timezone'))->isoFormat('L LTS z');
    }

    /**
     * The changes as readable lines, e.g. "Name: old → new". Of a secret field only the fact of the change.
     *
     * @return list<string>
     */
    public function changeLines(): array
    {
        $lines = [];

        // Not $this->changes: inside the class that is Eloquent's own variable.
        foreach ($this->getAttributeValue('changes') ?? [] as $field => $change) {
            $lines[] = Labels::field($field).': '.match (true) {
                $change['secret'] ?? false => __('changed (secret)'),
                array_key_exists('old', $change) && array_key_exists('new', $change) => self::text($field, $change, 'old').' → '.self::text($field, $change, 'new'),
                default => self::text($field, $change, array_key_exists('new', $change) ? 'new' : 'old'),
            };
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $change
     */
    private static function text(string $field, array $change, string $side): string
    {
        $value = $change["{$side}_text"] ?? $change[$side];

        return match (true) {
            $value === null => __('(empty)'),
            $field === 'chooser_enabled' => $value ? __('automatic') : __('switched off'),
            is_bool($value) => $value ? __('yes') : __('no'),
            $field === 'role' => Role::tryFrom($value)?->getLabel() ?? $value,
            $field === 'severity' => Severity::tryFrom($value)?->getLabel() ?? $value,
            $field === 'color_scheme' => ColorScheme::tryFrom($value)?->getLabel() ?? $value,
            $field === 'locale' => Languages::names()[$value] ?? $value,
            $field === 'font' => Font::tryFrom($value)?->getLabel() ?? $value,
            default => (string) $value,
        };
    }

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }
}
