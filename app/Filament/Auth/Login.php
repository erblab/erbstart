<?php

namespace App\Filament\Auth;

use App\Support\LoginThrottle;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Login with a user name. On top of LoginThrottle the parent class allows five attempts a minute per address.
 */
class Login extends BaseLogin
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('username')
            ->label(__('User name'))
            ->required()
            ->string()
            ->maxLength(64)
            ->autocomplete('username')
            ->autofocus();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $username = Str::lower(trim($data['username']));

        if ($seconds = LoginThrottle::attempt($username)) {
            throw ValidationException::withMessages([
                'data.username' => __('Too many attempts with this user name. Try again in :minutes minutes.', ['minutes' => (int) ceil($seconds / 60)]),
            ]);
        }

        return ['username' => $username, 'password' => $data['password']];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages(['data.username' => __('Wrong user name or password.')]);
    }
}
