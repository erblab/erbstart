<?php

namespace App\Console\Commands;

use App\Console\ProgramCommand;
use App\Enums\Role;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Support\Labels;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * The only way to the first admin; there is none on the web. Also sets a new password for an existing user.
 *
 * It only asks for the password with hidden typing: there is no option for it on purpose, so that it cannot end up in
 * the shell history.
 */
class CreateAdmin extends ProgramCommand
{
    protected $signature = 'erbstart:admin';

    public function __construct()
    {
        $this->description = __('Add an admin, or give a new password to an existing user');

        parent::__construct();
    }

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error(__('This command only works in an interactive terminal.'));

            return self::FAILURE;
        }

        $username = Str::lower(trim(text(__('User name'), required: __('It has to be filled in.'), validate: fn (string $value) => $this->problem('username', Str::lower(trim($value)), ['max:64', 'regex:/^[a-z0-9._-]+$/']))));
        $user = User::withTrashed()->where('username', $username)->first();

        if ($user?->trashed()) {
            $this->error(__('":name" is in the trash. Restore it first.', ['name' => $username]));

            return self::FAILURE;
        }

        $name = $user ? $user->name : text(__('Name'), required: __('It has to be filled in.'), validate: fn (string $value) => $this->problem('name', $value, ['max:255']));

        if ($user) {
            $this->info(__('":name" already exists: the user gets a new password, the role stays the same.', ['name' => $username]));
        }

        $password = password(__('Password (at least :min characters)', ['min' => StrongPassword::MIN_LENGTH]), required: __('It has to be filled in.'), validate: fn (string $value) => $this->problem('password', $value, [new StrongPassword]));
        password(__('Password again'), required: __('It has to be filled in.'), validate: fn (string $value) => $value === $password ? null : __('The two passwords are not the same.'));

        if ($user) {
            $user->update(['password' => $password]);
            $this->info(__('The new password of ":name" is in use.', ['name' => $username]));
        } else {
            User::create(['name' => $name, 'username' => $username, 'password' => $password, 'role' => Role::Admin]);
            $this->info(__('The admin ":name" is ready.', ['name' => $username]));
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<mixed>  $rules
     */
    private function problem(string $field, string $value, array $rules): ?string
    {
        return Validator::make([$field => $value], [$field => $rules], attributes: [$field => Labels::field($field)])->errors()->first($field) ?: null;
    }
}
