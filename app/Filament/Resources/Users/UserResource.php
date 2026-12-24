<?php

namespace App\Filament\Resources\Users;

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Filament\Support\PasswordInput;
use App\Models\User;
use App\Support\PlainText;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): string
    {
        return __('System');
    }

    public static function getModelLabel(): string
    {
        return __('user');
    }

    public static function getPluralModelLabel(): string
    {
        return __('users');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(255),
            TextInput::make('username')->label(__('User name'))->required()->maxLength(64)
                ->regex('/^[A-Za-z0-9._-]+$/')
                ->dehydrateStateUsing(fn (string $state): string => mb_strtolower($state))
                ->unique()
                ->helperText(__('Letters without accents, digits, dot, hyphen and underscore. It is used for logging in.')),
            Select::make('role')->label(__('Role'))->options(Role::class)->required()->default(Role::Editor)->selectablePlaceholder(false)->live(),
            Select::make('units')->label(__('Units'))->relationship('units', 'name')->multiple()->preload()
                ->visible(fn (Get $get): bool => ! in_array($get('role'), [Role::Admin, Role::Admin->value], true))
                ->helperText(__('The editor can change the content of these units.')),
            PasswordInput::make('password')
                ->label(fn (string $operation): string => $operation === 'create' ? __('Password') : __('New password'))
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state)),
            Toggle::make('is_active')->label(__('Active'))->default(true)
                ->helperText(__('A user who is switched off is logged out at once and cannot log in again.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search): Builder => $query->whereKey(
                User::query()->with('units')->get()->filter(fn (User $user): bool => PlainText::matches([$user->name, $user->username, ...$user->units->pluck('name')], $search))->modelKeys()
            ))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->sortable(),
                TextColumn::make('username')->label(__('User name'))->sortable(),
                TextColumn::make('role')->label(__('Role'))->badge()->color('gray'),
                TextColumn::make('units.name')->label(__('Units'))->badge()->color('gray')->placeholder('–'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([
                EditAction::make()->slideOver(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
