<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Invented users for the tests.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public const PASSWORD = 'invented words for testing';

    private static ?string $hash = null;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->regexify('[a-z]{8}'),
            'password' => self::$hash ??= Hash::make(self::PASSWORD),
            'role' => Role::Editor,
            'is_active' => true,
        ];
    }

    public function admin(): static
    {
        return $this->state(['role' => Role::Admin]);
    }
}
