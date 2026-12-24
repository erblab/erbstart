<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Support\Make;
use Tests\TestCase;

class CreateAdminTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'seven purple teapots';

    public function test_first_admin_is_made_on_the_command_line(): void
    {
        $this->artisan('erbstart:admin')
            ->expectsQuestion('User name', 'Sample.Admin')
            ->expectsQuestion('Name', 'Sample Admin')
            ->expectsQuestion('Password (at least 14 characters)', self::PASSWORD)
            ->expectsQuestion('Password again', self::PASSWORD)
            ->doesntExpectOutputToContain(self::PASSWORD)
            ->assertSuccessful();

        $user = User::sole();
        $this->assertSame(['sample.admin', Role::Admin, true], [$user->username, $user->role, $user->is_active]);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
    }

    public function test_weak_password_is_refused(): void
    {
        foreach (['thirteen char', 'password123456'] as $weak) {
            try {
                $this->artisan('erbstart:admin')
                    ->expectsQuestion('User name', 'sample.admin')
                    ->expectsQuestion('Name', 'Sample Admin')
                    ->expectsQuestion('Password (at least 14 characters)', $weak)
                    ->run();
            } catch (\Throwable) {
                // Asked again, and the test has no further answer.
            }

            $this->assertSame(0, User::count(), $weak);
        }
    }

    public function test_forgotten_password_can_be_replaced_but_the_role_stays(): void
    {
        $user = Make::editor();

        $this->artisan('erbstart:admin')
            ->expectsQuestion('User name', $user->username)
            ->expectsQuestion('Password (at least 14 characters)', self::PASSWORD)
            ->expectsQuestion('Password again', self::PASSWORD)
            ->assertSuccessful();

        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
        $this->assertSame(Role::Editor, $user->fresh()->role);
    }

    public function test_password_cannot_be_given_as_a_parameter(): void
    {
        $definition = Artisan::all()['erbstart:admin']->getDefinition();
        $this->assertSame([], $definition->getArguments());
        $this->assertArrayNotHasKey('password', $definition->getOptions());

        $this->artisan('erbstart:admin', ['--no-interaction' => true])->assertFailed();
    }

    public function test_admin_cannot_be_made_on_the_web_even_without_any_user(): void
    {
        $this->assertSame(0, User::count());

        foreach (['/register', '/admin/register', '/setup', '/setup.php', '/install', '/admin/setup', '/admin/password-reset/request'] as $path) {
            $this->get($path)->assertNotFound();
            $this->post($path)->assertNotFound();
        }

        $this->get('/admin/users')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertDontSee('register')->assertDontSee('setup');

        // Nothing else is reachable than what is listed here; a new route has to be thought over.
        $routes = collect(Route::getRoutes())->map(fn ($route): string => preg_replace('/^livewire-[0-9a-f]+/', 'livewire', $route->uri()))->unique()->sort()->values()->all();
        $this->assertSame([
            '/', 'admin', 'admin/categories', 'admin/footer-links', 'admin/handbooks', 'admin/handbooks/{language}/{picture}', 'admin/links', 'admin/log', 'admin/login', 'admin/logout', 'admin/look', 'admin/messages', 'admin/network-check', 'admin/password',
            'admin/quick-links', 'admin/save-and-load', 'admin/trash', 'admin/units', 'admin/users',
        ], array_values(array_filter($routes, fn (string $uri): bool => ! str_starts_with($uri, 'livewire') && ! str_starts_with($uri, 'filament') && $uri !== 'up')));
        $this->assertSame(0, User::count());
    }
}
