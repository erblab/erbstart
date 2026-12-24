<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\LoginThrottle;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\Make;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ?string $form = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Without the constant response time that hides whether a name exists; otherwise this file would take minutes.
        config(['auth.timebox_duration' => 0]);
        $this->user = Make::admin(['username' => 'sample.user']);
    }

    public function test_guest_is_sent_to_the_login_page(): void
    {
        foreach (['/admin', '/admin/users', '/admin/log', '/admin/trash', '/admin/password'] as $path) {
            $this->get($path)->assertRedirect('/admin/login');
        }
    }

    public function test_user_logs_in_with_the_user_name(): void
    {
        $this->assertNull($this->attempt(' Sample.User ', UserFactory::PASSWORD));

        $this->assertAuthenticatedAs($this->user);
    }

    public function test_wrong_name_and_wrong_password_look_the_same(): void
    {
        $this->assertSame('Wrong user name or password.', $this->attempt('sample.user', 'wrong password'));
        $this->assertSame('Wrong user name or password.', $this->attempt('nobody', 'wrong password'));
        $this->assertGuest();
    }

    public function test_switched_off_and_deleted_users_cannot_log_in(): void
    {
        Make::admin();
        $this->user->update(['is_active' => false]);
        $this->assertSame('Wrong user name or password.', $this->attempt('sample.user', UserFactory::PASSWORD));

        $this->user->update(['is_active' => true]);
        $this->user->delete();
        $this->assertSame('Wrong user name or password.', $this->attempt('sample.user', UserFactory::PASSWORD));
        $this->assertGuest();
    }

    public function test_lock_belongs_to_the_account_and_the_computer_together(): void
    {
        $this->failTimes(LoginThrottle::MAX_PER_PAIR, '192.0.2.1');

        $this->assertSame('Too many attempts with this user name. Try again in 15 minutes.', $this->attempt('sample.user', UserFactory::PASSWORD, '192.0.2.1'));
        $this->assertGuest();

        // Another account from the same computer, and the same account from another computer, still work.
        $other = Make::admin(['username' => 'other.user']);
        $this->assertNull($this->attempt('other.user', UserFactory::PASSWORD, '192.0.2.1'));
        $this->assertAuthenticatedAs($other);
        auth()->logout();

        $this->assertNull($this->attempt('sample.user', UserFactory::PASSWORD, '192.0.2.2'));
        $this->assertAuthenticatedAs($this->user);
        auth()->logout();

        // The owner's login elsewhere does not open the lock of the guessing computer; time does.
        $this->assertNotNull($this->attempt('sample.user', UserFactory::PASSWORD, '192.0.2.1'));
        $this->travel(LoginThrottle::SECONDS + 1)->seconds();
        $this->assertNull($this->attempt('sample.user', UserFactory::PASSWORD, '192.0.2.1'));
    }

    public function test_one_computer_cannot_lock_the_account_however_long_it_tries(): void
    {
        $this->failTimes(LoginThrottle::MAX_PER_ACCOUNT * 2, '192.0.2.1');

        $this->assertNull($this->attempt('sample.user', UserFactory::PASSWORD, '192.0.2.2'));
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_guessing_from_many_computers_reaches_the_common_limit(): void
    {
        foreach (range(1, LoginThrottle::MAX_PER_ACCOUNT / 5) as $computer) {
            $this->failTimes(5, "198.51.100.{$computer}");

            // The owner logging in meanwhile does not start the count again.
            if ($computer === 10) {
                $this->assertNull($this->attempt('sample.user', UserFactory::PASSWORD, '192.0.2.2'));
                auth()->logout();
            }
        }

        $this->assertSame('Too many attempts with this user name. Try again in 15 minutes.', $this->attempt('sample.user', UserFactory::PASSWORD, '203.0.113.1'));
        $this->assertGuest();
    }

    public function test_ipv6_computer_cannot_get_around_the_lock_by_changing_its_address(): void
    {
        foreach (range(1, LoginThrottle::MAX_PER_PAIR) as $i) {
            $this->failTimes(1, "2001:db8:0:1::{$i}");
        }

        $this->assertNotNull($this->attempt('sample.user', UserFactory::PASSWORD, '2001:db8:0:1:ffff::1'));
        $this->assertNull($this->attempt('sample.user', UserFactory::PASSWORD, '2001:db8:0:2::1'));
    }

    public function test_unknown_account_is_locked_the_same_way(): void
    {
        $this->failTimes(LoginThrottle::MAX_PER_PAIR, '192.0.2.1', 'nobody');

        $this->assertSame('Too many attempts with this user name. Try again in 15 minutes.', $this->attempt('nobody', 'x', '192.0.2.1'));
    }

    public function test_successful_login_starts_the_computer_anew(): void
    {
        foreach (range(1, 3) as $round) {
            $this->failTimes(LoginThrottle::MAX_PER_PAIR - 1, '192.0.2.1');
            $this->assertNull($this->attempt('sample.user', UserFactory::PASSWORD, '192.0.2.1'));
            auth()->logout();
        }
    }

    public function test_five_attempts_a_minute_from_one_address(): void
    {
        foreach (range(1, 5) as $i) {
            $this->assertNotNull($this->attempt("name{$i}", 'x', slow: false));
        }

        $this->assertNotNull($this->attempt('sample.user', UserFactory::PASSWORD, slow: false));
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->assertNull($this->attempt('sample.user', UserFactory::PASSWORD, slow: false));
    }

    public function test_logins_are_logged_without_what_was_typed(): void
    {
        $this->attempt('sample.user', 'typed password');
        $this->attempt('typed password in the wrong field', 'x');
        $this->attempt('sample.user', UserFactory::PASSWORD);

        $this->assertSame(['login_failed', 'login_failed', 'login'], AuditLog::where('event', 'like', 'login%')->orderBy('id')->pluck('event')->all());
        $this->assertStringNotContainsString('typed password', AuditLog::all()->toJson());
    }

    public function test_forwarded_address_is_not_believed_by_default(): void
    {
        $this->attempt('sample.user', 'x');
        $this->get('/admin/login', ['X-Forwarded-For' => '203.0.113.99'])->assertOk();
        $this->assertSame('127.0.0.1', request()->ip());

        config(['trustedproxy.proxies' => '127.0.0.1']);
        $this->get('/admin/login', ['X-Forwarded-For' => '203.0.113.99'])->assertOk();
        $this->assertSame('203.0.113.99', request()->ip());

        config(['trustedproxy.proxies' => '192.0.2.10, 192.0.2.11']);
        $this->get('/admin/login', ['X-Forwarded-For' => '203.0.113.99'])->assertOk();
        $this->assertSame('127.0.0.1', request()->ip());
    }

    private function failTimes(int $times, string $ip, string $username = 'sample.user'): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->assertNotNull($this->attempt($username, 'wrong password', $ip));
        }
    }

    /**
     * Sends the login form as a browser would, always without cookies: every attempt is a new session.
     *
     * @param  bool  $slow  as if a minute had passed, so the parent class's own limit of five a minute does not interfere
     * @return ?string the error message, or null after a successful login
     */
    private function attempt(string $username, string $password, string $ip = '127.0.0.1', bool $slow = true): ?string
    {
        if ($slow) {
            RateLimiter::clear('livewire-rate-limiter:'.sha1(Login::class.'|authenticate|'.$ip));
        }

        auth()->forgetGuards();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');

        $this->form ??= html_entity_decode(str($this->get('/admin/login')->getContent())->match('/wire:snapshot="([^"]*Login[^"]*)"/')->value());

        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson(app('livewire')->getUpdateUri(), ['components' => [[
            'snapshot' => $this->form,
            'updates' => ['data.username' => $username, 'data.password' => $password],
            'calls' => [['path' => '', 'method' => 'authenticate', 'params' => []]],
        ]]], ['X-Livewire' => '1'])->assertOk()->json('components.0');

        if (isset($response['effects']['redirect'])) {
            return null;
        }

        return json_decode($response['snapshot'], true)['memo']['errors']['data.username'][0] ?? $this->notification()[0] ?? 'no message';
    }
}
