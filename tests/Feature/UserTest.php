<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Auth\ChangePassword;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use App\Rules\StrongPassword;
use Database\Factories\UserFactory;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Make;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'seven purple teapots';

    public function test_admin_adds_changes_and_deletes_a_user(): void
    {
        $unit = Make::unit('one');
        $this->actingAs(Make::admin());

        Livewire::test(ManageUsers::class)
            ->callAction('create', ['name' => ' Sample Editor ', 'username' => 'Sample.Editor', 'role' => Role::Editor, 'units' => [$unit->id], 'password' => self::NEW_PASSWORD, 'is_active' => true])
            ->assertHasNoFormErrors();

        $user = User::firstWhere('username', 'sample.editor');
        $this->assertSame(['Sample Editor', Role::Editor, [$unit->id]], [$user->name, $user->role, $user->unitIds()]);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));

        // An empty password field leaves the password alone.
        Livewire::test(ManageUsers::class)->callAction(TestAction::make(EditAction::class)->table($user), ['name' => 'Renamed'])->assertHasNoFormErrors();
        $this->assertSame('Renamed', $user->fresh()->name);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertSame([$unit->id], $user->unitIds());

        Livewire::test(ManageUsers::class)->callAction(TestAction::make(DeleteAction::class)->table($user));
        $this->assertSoftDeleted($user);
    }

    public function test_weak_password_cannot_be_saved_anywhere(): void
    {
        $admin = Make::admin();
        $user = Make::editor();
        $before = DB::table('users')->orderBy('id')->pluck('password', 'id')->all();
        $this->actingAs($admin);

        foreach (['x', 'thirteen char', 'password123456', Hash::make('x')] as $weak) {
            Livewire::test(ManageUsers::class)
                ->callAction('create', ['name' => 'x', 'username' => 'new.user', 'role' => Role::Editor, 'password' => $weak])
                ->assertHasFormErrors(['password']);

            Livewire::test(ManageUsers::class)
                ->callAction(TestAction::make(EditAction::class)->table($user), ['password' => $weak])
                ->assertHasFormErrors(['password']);

            Livewire::test(ChangePassword::class)
                ->fillForm(['currentPassword' => UserFactory::PASSWORD, 'password' => $weak, 'passwordConfirmation' => $weak])
                ->call('save')->assertHasFormErrors(['password']);

            if (! Hash::isHashed($weak)) {
                $this->assertRefused(fn () => $user->update(['password' => $weak]));
                $this->assertRefused(fn () => User::create(['name' => 'x', 'username' => 'new.user', 'password' => $weak]));
            }
        }

        $this->assertSame($before, DB::table('users')->orderBy('id')->pluck('password', 'id')->all());
    }

    #[DataProvider('passwords')]
    public function test_common_passwords_are_refused(string $password, bool $good): void
    {
        $this->assertSame($good, Validator::make(['p' => $password], ['p' => [new StrongPassword]])->passes());
    }

    public static function passwords(): array
    {
        return collect([
            'short' => false,
            'thirteen char' => false,
            'fourteen chars' => true,
            'ááááéééőőűű' => false,
            'seven purple teapots' => true,
            'Tarka lábas gyöngyike' => true,
            'x8$Kq!mP2vL9#rTz' => true,
            'Password123456' => false,
            'P@ssw0rd123456' => false,
            'password-password' => false,
            'Jelszó12345678' => false,
            'jelszojelszojelszo' => false,
            'Administrator1' => false,
            'admin.admin.2026' => false,
            '12345678901234' => false,
            '09876543210987' => false,
            'qwertyuiopasdf' => false,
            'QwertzuiopASDFGH' => false,
            '1qaz2wsx3edc4rfv' => false,
            'abcdefghijklmnop' => false,
            'aaaaaaaaaaaaaaaa' => false,
            'abababababababab' => false,
            'hunter2hunter2hunter2' => false,
            'correct horse battery staple' => false,
            'Welcome to erbstart 2026!' => false,
            str_repeat('invented words ', 6) => false,
        ])->mapWithKeys(fn (bool $good, string $password): array => [$password => [$password, $good]])->all();
    }

    public function test_user_changes_the_own_password_with_the_current_one(): void
    {
        $user = Make::editor();
        $this->actingAs($user);

        Livewire::test(ChangePassword::class)
            ->fillForm(['currentPassword' => 'wrong', 'password' => self::NEW_PASSWORD, 'passwordConfirmation' => self::NEW_PASSWORD])
            ->call('save')->assertHasFormErrors(['currentPassword']);
        $this->assertTrue(Hash::check(UserFactory::PASSWORD, $user->fresh()->password));

        Livewire::test(ChangePassword::class)
            ->fillForm(['currentPassword' => UserFactory::PASSWORD, 'password' => self::NEW_PASSWORD, 'passwordConfirmation' => self::NEW_PASSWORD])
            ->call('save')->assertHasNoFormErrors();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_last_active_admin_cannot_be_removed_in_any_way(): void
    {
        $admin = Make::admin();
        Make::admin(['is_active' => false]);
        Make::admin()->delete();

        $this->assertRefused(fn () => $admin->fresh()->update(['role' => Role::Editor]));
        $this->assertRefused(fn () => $admin->fresh()->update(['is_active' => false]));
        $this->assertRefused(fn () => $admin->fresh()->delete());
        $this->assertRefused(fn () => $admin->fresh()->forceDelete());

        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)->callAction(TestAction::make(EditAction::class)->table($admin), ['is_active' => false]);
        $this->assertSame('The last active admin cannot be deleted, switched off or made an editor.', $this->notification()[0]);
        $this->assertTrue($admin->fresh()->is_active);

        // With a second one it is possible.
        auth()->forgetUser();
        Make::admin();
        $admin->fresh()->update(['role' => Role::Editor]);
        $this->assertSame(Role::Editor, $admin->fresh()->role);
    }

    public function test_switching_off_deleting_and_a_new_password_end_the_open_sessions(): void
    {
        Make::admin();

        foreach ([
            fn (User $user) => $user->update(['is_active' => false]),
            fn (User $user) => $user->delete(),
            fn (User $user) => $user->update(['password' => self::NEW_PASSWORD]),
        ] as $number => $action) {
            $user = Make::admin();
            $token = $user->remember_token;
            $cookie = $this->openSession($user);
            $this->withSessionCookie($cookie)->get('/admin/password')->assertOk();

            $action($user->fresh());

            $this->withSessionCookie($cookie)->get('/admin')->assertRedirect('/admin/login');
            $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count(), "action {$number}");
            $number === 1 || $this->assertNotSame($token, User::find($user->id)->remember_token);
        }
    }

    public function test_switched_off_user_is_shut_out_even_if_the_session_is_still_there(): void
    {
        $user = Make::editor();
        $cookie = $this->openSession($user);
        DB::table('users')->where('id', $user->id)->update(['is_active' => false]);

        $this->withSessionCookie($cookie)->get('/admin')->assertForbidden();
    }

    public function test_changing_the_own_password_keeps_this_session_and_ends_the_others(): void
    {
        config(['session.driver' => 'database']);
        $user = Make::editor();
        $this->actingAs($user);
        session()->start();
        request()->setLaravelSession(session()->driver());

        foreach ([session()->getId(), 'other-computer'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        }

        $user->update(['password' => self::NEW_PASSWORD]);

        $this->assertSame([session()->getId()], DB::table('sessions')->pluck('id')->all());
    }

    /**
     * Logs in with a real session in the database, as a browser would, and gives back its cookie.
     */
    private function openSession(User $user): string
    {
        config(['session.driver' => 'database']);
        $this->forgetEverything();
        $this->withSession([auth()->guard()->getName() => $user->id])->get('/admin/password')->assertOk();

        return session()->getId();
    }

    private function withSessionCookie(string $id): static
    {
        $this->forgetEverything();

        return $this->withCookie(config('session.cookie'), $id);
    }

    private function forgetEverything(): void
    {
        auth()->forgetGuards();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        app()->forgetInstance('auth.driver');
    }
}
