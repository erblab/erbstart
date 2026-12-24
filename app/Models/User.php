<?php

namespace App\Models;

use App\Enums\Role;
use App\Exceptions\RuleViolation;
use App\Models\Assignments\UserUnit;
use App\Models\Concerns\Tracked;
use App\Policies\UserPolicy;
use App\Rules\StrongPassword;
use App\Support\Labels;
use App\Support\Languages;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use SensitiveParameter;

/**
 * @property int $id
 * @property string $name
 * @property string $username
 * @property Role $role
 * @property bool $is_active
 * @property ?string $locale the language of the screens; empty: that of the installation
 * @property ?Carbon $deleted_at
 */
#[Fillable(['name', 'username', 'password', 'role', 'is_active', 'locale'])]
#[Hidden(['password', 'remember_token'])]
#[UsePolicy(UserPolicy::class)]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, SoftDeletes, Tracked;

    protected $attributes = [
        'role' => Role::Editor->value,
        'is_active' => true,
    ];

    /**
     * A switched-off user can neither log in nor go on with an open session.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /**
     * The units whose content the user may edit. An admin may edit everything, whatever is listed here.
     */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'user_unit')->using(UserUnit::class);
    }

    /**
     * Always read again, so that a withdrawn unit counts at once.
     *
     * @return list<int>
     */
    public function unitIds(): array
    {
        return $this->units()->pluck('units.id')->all();
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(UserUnit::class);
    }

    public function recordLabel(): string
    {
        return "{$this->name} ({$this->username})";
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // A user in the trash keeps the name, otherwise it could not be restored.
            'username' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($this->getKey())],
            'password' => ['required'],
            'role' => ['required', Rule::enum(Role::class)],
            'is_active' => ['boolean'],
            'locale' => Languages::rule($this->getRawOriginal('locale')),
        ];
    }

    /**
     * Ends every open session of the user, except the one named.
     */
    public function endSessions(?string $except = null): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $this->getKey())->when($except, fn ($query) => $query->where('id', '!=', $except))->delete();
        }
    }

    protected static function booted(): void
    {
        static::updating(function (self $user): void {
            if (! $user->isAdmin() || ! $user->is_active) {
                $user->protectLastAdmin();
            }

            // Makes the "remember me" cookies worthless too.
            if ($user->isDirty('password') || ! $user->is_active) {
                $user->setRememberToken(Str::random(60));
            }
        });

        static::updated(function (self $user): void {
            if (! $user->is_active) {
                $user->endSessions();
            } elseif ($user->wasChanged('password')) {
                $user->endSessions(except: auth()->id() === $user->getKey() && request()->hasSession() ? request()->session()->getId() : null);
            }
        });

        static::deleting(fn (self $user) => $user->protectLastAdmin());
        static::deleted(fn (self $user) => $user->endSessions());
    }

    /**
     * Saving and deleting run in a transaction that holds the write lock, so two requests at once cannot do it either.
     */
    private function protectLastAdmin(): void
    {
        $activeAdmins = fn () => self::query()->where('role', Role::Admin)->where('is_active', true);

        if ($activeAdmins()->whereKey($this->getKey())->exists() && $activeAdmins()->whereKeyNot($this->getKey())->doesntExist()) {
            throw new RuleViolation(__('The last active admin cannot be deleted, switched off or made an editor.'));
        }
    }

    protected function parts(): array
    {
        return ['assignments'];
    }

    protected function isOnStartPage(): bool
    {
        return false;
    }

    /**
     * The login does not tell upper and lower case apart, so it is stored in lower case.
     */
    protected function username(): Attribute
    {
        return Attribute::set(fn (?string $value): string => Str::lower(trim((string) $value)));
    }

    /**
     * Every way of setting a password leads through here, so none of them can store a weak one.
     */
    protected function password(): Attribute
    {
        return Attribute::set(function (#[SensitiveParameter] ?string $value): string {
            // The forms of Filament hand over the hash, after checking the same rule. Typed text that looks like a hash
            // is refused by the rule itself.
            if (Hash::isHashed((string) $value)) {
                return (string) $value;
            }

            $validator = Validator::make(['password' => $value], ['password' => ['required', new StrongPassword]], attributes: ['password' => Labels::field('password')]);

            return $validator->fails() ? throw new RuleViolation($validator->errors()->first()) : Hash::make((string) $value);
        });
    }

    protected function casts(): array
    {
        return ['role' => Role::class, 'is_active' => 'boolean'];
    }
}
