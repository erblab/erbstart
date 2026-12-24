<?php

namespace Tests\Feature;

use App\Filament\Resources\Links\LinkResource;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Make;
use Tests\Support\Screens;
use Tests\TestCase;

class WebSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/admin/links', '/admin/categories', '/admin/quick-links', '/admin/messages', '/admin/footer-links', '/admin/units', '/admin/users', '/admin/network-check', '/admin/handbooks', '/admin/log', '/admin/trash', '/admin/password'];

    public function test_editor_gets_no_password_hash_and_no_data_of_other_users(): void
    {
        $unit = Make::unit('one');
        $editor = Make::editor($unit);
        $others = [Make::admin(), Make::editor($unit)];
        $this->actingAs($others[0]);
        Make::link([$unit])->delete();
        [$mine, $common] = [Make::link([$unit], ['name' => 'Mine']), Make::link([], ['name' => 'Common'])];
        $others[1]->update(['name' => 'Colleague Name']);
        auth()->forgetUser();
        $this->actingAs($editor);

        foreach (self::PAGES as $path) {
            $response = $this->get($path);
            $this->assertHidesUsers($response->getContent(), $others, $path);

            // The background requests of every page component, with everything the browser gets back.
            foreach ($this->snapshots($response) as $snapshot) {
                $background = $this->livewire($snapshot);
                $this->assertHidesUsers($background->getContent(), $others, "background request of {$path}");
            }
        }

        // The panels too: the forms, the preview, and what goes back and forth while typing.
        foreach (Screens::RESOURCES as $resource) {
            $resource::canAccess() && $this->assertHidesUsers($this->everythingSent(Screens::open($resource)->mountAction(CreateAction::class)), $others, "new {$resource}");
        }
        foreach ([[$mine, EditAction::class], [$common, 'own']] as [$link, $action]) {
            $page = Screens::edit(Screens::open(LinkResource::class), $link, $action);
            $this->assertHidesUsers($this->everythingSent($page), $others, "panel of {$link->name}");
            $this->assertHidesUsers($this->everythingSent($page->set("mountedActions.0.data.own.{$unit->id}.note", 'x')), $others, "typing on {$link->name}");
        }

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/log')->assertForbidden();
        Livewire::test(ManageUsers::class)->assertForbidden();
        $this->assertStringNotContainsString('password', $others[0]->fresh()->toJson());
        $this->assertStringNotContainsString('remember_token', $others[0]->fresh()->toJson());
    }

    public function test_not_even_the_admin_gets_a_password_hash(): void
    {
        $user = Make::editor();
        $this->actingAs(Make::admin());

        foreach (self::PAGES as $path) {
            $response = $this->get($path)->assertOk();
            $this->assertStringNotContainsString('$2y$', $response->getContent(), $path);

            foreach ($this->snapshots($response) as $snapshot) {
                $this->assertStringNotContainsString('$2y$', $this->livewire($snapshot)->assertOk()->getContent(), $path);
            }
        }

        $page = Livewire::test(ManageUsers::class)->mountAction(TestAction::make(EditAction::class)->table($user));
        $this->assertStringNotContainsString('$2y$', $page->html().json_encode($page->snapshot));
    }

    public function test_bad_requests_reveal_nothing_about_the_inside(): void
    {
        $admin = Make::admin();
        $long = str_repeat('x', 5000);
        $queries = [
            'page[]=1', 'page=-1', "page={$long}", 'page=9999999999999999999999', 'search[]=x', 'search[a][b]=x', "search={$long}", 'sort[]=x', 'sort=password:desc', 'sort=nothing:x',
            'filters=x', 'filters[type]=x', 'filters[type][value][]=x', 'filters[event][value][]=x', 'filters[subject_type][value]=nothing', 'tableRecordsPerPage[]=x', 'tab[]=x',
            'action[]=x', 'action=nothing', 'tableAction=edit&tableActionRecord[]=1', 'tableAction=edit&tableActionRecord=999', 'nothing[]=x', '%00=%00', 'a=%FF%FE', 'u[]=x', 'c[]=x',
        ];
        $paths = ['/', '/nothing', '/admin/nothing', '/admin/users/999', '/admin/users/999/edit', '/admin/log/x', '/livewire/update', '/storage/x', '/up'];

        foreach ([null, $admin] as $user) {
            auth()->forgetGuards();
            $user && $this->actingAs($user);

            foreach ([...array_map(fn (string $query): string => "/admin/login?{$query}", $queries), ...$paths] as $url) {
                $this->assertRevealsNothing($this->get($url), $url);
                $this->assertRevealsNothing($this->getJson($url), "JSON {$url}");
                $this->assertRevealsNothing($this->post($url, ['x' => ['y']]), "POST {$url}");
            }

            if ($user) {
                foreach ([...self::PAGES, '/admin'] as $path) {
                    foreach ($queries as $query) {
                        $this->assertRevealsNothing($this->get("{$path}?{$query}"), "{$path}?".substr($query, 0, 60));
                    }
                }
            }
        }
    }

    public function test_forged_background_requests_reveal_nothing_about_the_inside(): void
    {
        $this->actingAs(Make::admin());
        $snapshot = $this->snapshots($this->get('/admin/users'))[0];

        foreach ([
            ['components' => 'x'],
            ['components' => [['snapshot' => 'x', 'updates' => [], 'calls' => []]]],
            ['components' => [['snapshot' => str_replace('users', 'nothing', $snapshot), 'updates' => [], 'calls' => []]]],
            ['components' => [['snapshot' => $snapshot, 'updates' => ['nothing' => ['x' => 'y']], 'calls' => []]]],
            ['components' => [['snapshot' => $snapshot, 'updates' => ['tableFilters' => 'x', 'tableSort' => ['x']], 'calls' => []]]],
            ['components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'nothing', 'params' => []]]]]],
            ['components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'mountTableAction', 'params' => ['edit', ['x' => 'y']]]]]]],
            [],
        ] as $number => $payload) {
            $this->assertRevealsNothing($this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => '1']), "payload {$number}");
        }
    }

    public function test_json_error_does_not_name_a_class(): void
    {
        Route::get('/test-missing', fn () => User::findOrFail(999));
        Route::get('/test-crash', fn () => throw new \RuntimeException('Secret detail in '.base_path()));

        $this->getJson('/test-missing')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        $this->getJson('/test-crash')->assertStatus(500)->assertExactJson(['message' => 'Internal Server Error']);
        $this->assertRevealsNothing($this->get('/test-missing'), 'missing');
        $this->assertRevealsNothing($this->get('/test-crash'), 'crash');
    }

    public function test_session_cookie_and_security_headers(): void
    {
        config(['session.driver' => 'database']);
        $cookie = collect($this->get('https://localhost/admin/login')->headers->getCookies())->firstOrFail(fn ($cookie): bool => $cookie->getName() === 'erbstart-session');
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());

        $this->actingAs(Make::admin());
        foreach (['/' => 503, '/admin' => 302, '/admin/links' => 200, '/admin/users' => 200, '/nothing' => 404, '/admin/users/x' => 404, '/up' => 200] as $path => $status) {
            $response = $this->get($path)->assertStatus($status)
                ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy', 'same-origin');
            $policy = $response->headers->get('Content-Security-Policy');
            foreach (["default-src 'self'", "connect-src 'self'", "frame-ancestors 'none'", "object-src 'none'", "form-action 'self'", "base-uri 'self'"] as $part) {
                $this->assertStringContainsString($part, $policy, $path);
            }
            $this->assertDoesNotMatchRegularExpression('~https?:|\*~', $policy);
        }
    }

    public function test_pages_call_no_outside_address(): void
    {
        $this->assertCallsNobody($this->get('/admin/login'));
        $this->actingAs(Make::admin());

        foreach (self::PAGES as $path) {
            $this->assertCallsNobody($this->get($path));
        }
    }

    public function test_default_configuration_is_safe(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^APP_DEBUG=false$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_ENV=production$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_KEY=$/m', $env);
        $this->assertDoesNotMatchRegularExpression('/^TRUSTED_PROXIES=/m', $env);
        $this->assertNull(config('trustedproxy.proxies'));
    }

    public function test_only_the_public_folder_is_on_the_web(): void
    {
        $public = collect(scandir(public_path()))->diff(['.', '..', 'css', 'js', 'fonts', 'img'])->values()->all();
        $this->assertSame(['.htaccess', 'favicon.ico', 'index.php', 'robots.txt'], $public);
        $this->assertSame(['erb-on-dark.svg', 'erb-on-light.svg'], array_values(array_diff(scandir(public_path('img')), ['.', '..'])));

        // The web server itself is checked by tests/web-root.sh.
        foreach (['/README.md', '/LICENSE', '/Dockerfile', '/composer.json', '/.env', '/artisan', '/app/Models/User.php', '/storage/logs/erbstart.log', '/database/migrations'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    /**
     * @param  list<User>  $users
     */
    private function assertHidesUsers(string $content, array $users, string $where): void
    {
        $content = html_entity_decode($content);
        $this->assertStringNotContainsString('$2y$', $content, $where);

        foreach ($users as $user) {
            foreach ([$user->name, $user->username] as $hidden) {
                $this->assertStringNotContainsString($hidden, $content, $where);
            }
        }
    }

    private function everythingSent(Testable $page): string
    {
        return $page->html().json_encode([$page->snapshot, $page->effects], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function assertRevealsNothing(TestResponse $response, string $where): void
    {
        // Working pages always carry these two pieces of Livewire and Filament, whatever the request was.
        $content = html_entity_decode((string) preg_replace('/wire:snapshot="[^"]*"/', '', (string) $response->baseResponse->getContent()));
        $content = (string) preg_replace('/\.Illuminate(\\\\+)Notifications\\\\+Events\\\\+BroadcastNotificationCreated/', '', $content);

        foreach ([base_path(), '/var/www', 'vendor/', 'SQLSTATE', 'Stack trace', 'stacktrace', 'Exception', 'App\\Models', 'Illuminate\\', '.php'] as $detail) {
            $this->assertStringNotContainsString($detail, $content, "{$where}: {$detail}");
        }
    }

    private function assertCallsNobody(TestResponse $response): void
    {
        $response->assertOk();
        // The two links of the line at the bottom are only there to be clicked.
        $credit = array_map(fn (string $address): string => "<a href=\"{$address}\" target=\"_blank\" rel=\"noopener\">", [config('erbstart.credit.program'), config('erbstart.credit.maker')]);
        $content = str_replace($credit, '<a>', html_entity_decode($response->getContent()));
        preg_match_all('~(?:src|href|action|srcset)\s*=\s*["\']?((?:https?:)?//[^"\'\s>]+)|url\(["\']?((?:https?:)?//[^)"\']+)|@import~i', $content, $found);
        $outside = array_filter($found[0], fn (string $match): bool => ! str_contains($match, '//localhost'));

        $this->assertSame([], array_values($outside));
    }

    /**
     * @return list<string> the state of every component on the page, as the browser would send it back
     */
    private function snapshots(TestResponse $response): array
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', (string) $response->getContent(), $found);

        return array_map(html_entity_decode(...), $found[1]);
    }

    private function livewire(string $snapshot): TestResponse
    {
        return $this->postJson(app('livewire')->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => (object) [], 'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]]]],
        ], ['X-Livewire' => '1']);
    }
}
