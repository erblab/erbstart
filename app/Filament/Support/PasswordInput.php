<?php

namespace App\Filament\Support;

use App\Rules\StrongPassword;
use Filament\Forms\Components\TextInput;

/**
 * Field for setting a password. The rule is the same everywhere.
 */
class PasswordInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->label(__('Password'))
            ->password()
            ->revealable()
            ->autocomplete('new-password')
            ->rule(new StrongPassword)
            ->helperText(__('At least :min characters. Several unrelated words make a good one.', ['min' => StrongPassword::MIN_LENGTH]));
    }
}
