<?php

namespace App\Filament\Auth;

use App\Filament\Support\PasswordInput;
use Filament\Auth\Pages\EditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * Changing one's own password. Everything else about a user is up to the admin.
 * Saving it ends the user's sessions on every other computer.
 */
class ChangePassword extends EditProfile
{
    protected static ?string $slug = 'password';

    public static function getLabel(): string
    {
        return __('Change password');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('currentPassword')
                ->label(__('Current password'))
                ->password()
                ->revealable()
                ->autocomplete('current-password')
                ->required()
                ->rule('bail')
                ->string()
                ->currentPassword()
                ->dehydrated(false),
            PasswordInput::make('password')
                ->label(__('New password'))
                ->required()
                ->different('currentPassword')
                // The session is recognised by this value, so it has to be the hash already here.
                ->dehydrateStateUsing(fn (#[SensitiveParameter] string $state): string => Hash::make($state)),
            TextInput::make('passwordConfirmation')
                ->label(__('New password again'))
                ->password()
                ->revealable()
                ->autocomplete('new-password')
                ->required()
                ->same('password')
                ->dehydrated(false),
        ]);
    }

    protected function fillForm(): void
    {
        $this->form->fill();
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return __('The new password is in use.');
    }

    protected function afterSave(): void
    {
        $this->form->fill();
    }
}
