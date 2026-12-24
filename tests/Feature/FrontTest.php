<?php

namespace Tests\Feature;

use App\StartPage\Front;
use App\StartPage\PageStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Which ready-made page a visitor gets, and with what headers. Needs no database.
 */
class FrontTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private const NETWORKS = [
        ['198.18.2.77/32', 'desk'], ['2001:db8:1:5::/64', 'lab'], ['2001:db8:1::/48', 'red'], ['198.18.2.0/24', 'red'], ['198.18.20.0/24', 'blue'], ['198.18.200.0/24', 'lab'], ['198.18.0.0/16', 'house'],
    ];

    #[DataProvider('visitors')]
    public function test_unit_follows_from_the_network(string $address, string $expected): void
    {
        $this->publish(['red', 'blue', 'lab', 'desk', 'house'], ['networks' => self::NETWORKS]);

        $this->assertSame($expected, $this->pageFor(['REMOTE_ADDR' => $address]));
    }

    public static function visitors(): array
    {
        return [
            '198.18.2.x' => ['198.18.2.3', 'red'],
            '198.18.20.x' => ['198.18.20.3', 'blue'],
            '198.18.200.x' => ['198.18.200.3', 'lab'],
            'one computer within a network' => ['198.18.2.77', 'desk'],
            'the wide network around all of them' => ['198.18.3.3', 'house'],
            'IPv6' => ['2001:db8:1:1::9', 'red'],
            'narrower IPv6 network' => ['2001:db8:1:5::9', 'lab'],
            'IPv4 written as IPv6' => ['::ffff:198.18.20.3', 'blue'],
            'unknown address' => ['203.0.113.9', '_choose'],
            'unknown IPv6 address' => ['2001:db8:2::9', '_choose'],
            'no address at all' => ['', '_choose'],
        ];
    }

    public function test_forwarded_address_counts_only_from_a_listed_proxy(): void
    {
        $this->publish(['red', 'blue'], ['networks' => self::NETWORKS, 'proxies' => '192.0.2.1']);
        $forged = ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '198.18.2.3'];

        $this->assertSame('red', $this->pageFor(['REMOTE_ADDR' => '192.0.2.1'] + $forged));
        $this->assertSame('_choose', $this->pageFor($forged));
        $this->assertSame('blue', $this->pageFor(['REMOTE_ADDR' => '198.18.20.9'] + $forged));
        $this->assertSame('_choose', $this->pageFor(['REMOTE_ADDR' => '192.0.2.1'] + $forged, proxies: ''), 'The environment is stronger than what was set at publishing.');
        $this->assertSame('red', $this->pageFor($forged, proxies: '203.0.113.0/24'));
    }

    public function test_choice_is_remembered_where_the_network_tells_nothing(): void
    {
        $this->publish(['red', 'blue'], ['networks' => self::NETWORKS]);
        $unknown = ['REMOTE_ADDR' => '203.0.113.9'];

        [$status, $headers, $html] = $this->front(['REQUEST_URI' => '/blue?remember'] + $unknown, query: ['remember' => ''])->answer();
        $this->assertSame([303, '/blue', ''], [$status, $headers['Location'], $html]);
        $this->assertSame('erbstart-unit=blue; Max-Age=31536000; Path=/; HttpOnly; SameSite=Lax', $headers['Set-Cookie']);

        $cookies = ['erbstart-unit' => 'blue'];
        $this->assertSame('blue_choice', $this->pageFor($unknown, cookies: $cookies));
        $this->assertSame('red', $this->pageFor(['REMOTE_ADDR' => '198.18.2.3'], cookies: $cookies), 'A known network is stronger.');
        $this->assertSame('_choose', $this->pageFor($unknown, query: ['choose' => ''], cookies: $cookies));
        $this->assertSame('red_choice', $this->pageFor(['REQUEST_URI' => '/red'] + $unknown, cookies: $cookies));
        $this->assertArrayNotHasKey('Set-Cookie', $this->front(['REQUEST_URI' => '/red'] + $unknown)->answer()[1], 'Looking at a page is not a choice.');
        $this->assertSame('_choose', $this->pageFor($unknown, cookies: ['erbstart-unit' => 'deleted']));
    }

    /**
     * Who works in a unit must not end up on the page of another one because somebody clicked around on that computer.
     */
    public function test_on_a_known_network_nothing_can_be_chosen_or_remembered(): void
    {
        $this->publish(['red', 'blue'], ['networks' => self::NETWORKS]);
        $known = ['REMOTE_ADDR' => '198.18.2.3'];

        $this->assertSame('red', $this->pageFor($known));
        $this->assertSame('red', $this->pageFor($known, query: ['choose' => '']));
        $this->assertSame('blue', $this->pageFor(['REQUEST_URI' => '/blue'] + $known), 'It can be looked at by its address, but offers no choice.');

        [$status, $headers] = $this->front(['REQUEST_URI' => '/blue?remember'] + $known, query: ['remember' => ''])->answer();
        $this->assertSame([303, '/'], [$status, $headers['Location']]);
        $this->assertArrayNotHasKey('Set-Cookie', $headers);
    }

    /**
     * Where the admin has switched choosing off, no old link and no old cookie brings it back.
     */
    public function test_with_choosing_switched_off_an_unknown_network_gets_the_message(): void
    {
        $this->publish(['red', 'blue'], ['networks' => self::NETWORKS, 'chooser' => false]);
        $unknown = ['REMOTE_ADDR' => '203.0.113.9'];

        foreach ([[[], []], [['choose' => ''], []], [[], ['erbstart-unit' => 'blue']], [['choose' => ''], ['erbstart-unit' => 'blue']], [['remember' => ''], []], [['download' => ''], []]] as [$query, $cookies]) {
            $this->assertSame('_no-unit', $this->pageFor($unknown, $query, $cookies));
        }

        $this->assertSame(200, $this->front($unknown)->answer()[0]);
        $this->assertSame('blue', $this->pageFor(['REQUEST_URI' => '/blue'] + $unknown), 'It opens by its address, but the name of the unit leads nowhere.');
        $this->assertSame('red', $this->pageFor(['REMOTE_ADDR' => '198.18.2.3'], query: ['choose' => ''], cookies: ['erbstart-unit' => 'blue']));
        $this->assertSame('blue', $this->pageFor(['REQUEST_URI' => '/blue', 'REMOTE_ADDR' => '198.18.2.3']));

        foreach (['203.0.113.9' => '/blue', '198.18.2.3' => '/'] as $address => $leadsTo) {
            [$status, $headers] = $this->front(['REQUEST_URI' => '/blue?remember', 'REMOTE_ADDR' => $address], query: ['remember' => ''])->answer();
            $this->assertSame([303, $leadsTo], [$status, $headers['Location']]);
            $this->assertArrayNotHasKey('Set-Cookie', $headers);
        }
    }

    public function test_page_can_be_limited_to_the_own_network(): void
    {
        $this->publish(['red', 'blue', 'desk', 'alone'], ['networks' => self::NETWORKS, 'chooser' => false, 'own_network_only' => true], files: ['red', 'blue', 'alone']);
        $ask = fn (string $address, string $unit, array $query = [], array $server = [], ?string $proxies = null): ?array => $this->front(['REQUEST_URI' => "/{$unit}", 'REMOTE_ADDR' => $address] + $server, $query, ['erbstart-unit' => 'red'], $proxies)->answer();

        foreach (['198.18.2.3', '2001:db8:1:1::9', '::ffff:198.18.2.3'] as $own) {
            $this->assertSame([200, 'red'], [$ask($own, '')[0], $ask($own, '')[2]], $own);
            $this->assertSame([200, 'red'], [$ask($own, 'red')[0], $ask($own, 'red')[2]], $own);
            $this->assertSame('red_download', $ask($own, 'red', ['download' => ''])[2], $own);
        }

        foreach ([[], ['download' => ''], ['remember' => ''], ['choose' => ''], ['download' => ['x']]] as $query) {
            // From another unit to the own page; the narrower network counts here too, and a unit without a network is nobody's.
            foreach (['198.18.20.3' => 'red', '198.18.2.77' => 'red', '198.18.2.3' => 'alone', '2001:db8:1::9' => 'blue'] as $address => $unit) {
                [$status, $headers, $html] = $ask($address, $unit, $query);
                $this->assertSame([303, '/', ''], [$status, $headers['Location'], $html], $address);
                $this->assertSame([], array_intersect_key($headers, ['Set-Cookie' => 1, 'Content-Disposition' => 1]));
            }

            foreach (['red', 'alone'] as $unit) {
                foreach (['203.0.113.9', '2001:db8:2::9', ''] as $address) {
                    [$status, $headers, $html] = $ask($address, $unit, $query);
                    $this->assertSame([403, '_no-unit'], [$status, $html], $address);
                    $this->assertSame([], array_intersect_key($headers, ['Set-Cookie' => 1, 'Content-Disposition' => 1, 'Location' => 1]));
                }
            }
        }

        $this->assertSame([200, '_no-unit'], [$ask('203.0.113.9', '')[0], $ask('203.0.113.9', '')[2]]);
        $this->assertNull($ask('203.0.113.9', 'green'), 'There is no such unit.');

        // The forwarded address counts only from a listed proxy, whichever way somebody tries.
        $forged = ['HTTP_X_FORWARDED_FOR' => '198.18.2.3', 'HTTP_X_REAL_IP' => '198.18.2.3', 'HTTP_FORWARDED' => 'for=198.18.2.3', 'HTTP_CLIENT_IP' => '198.18.2.3'];
        $this->assertSame('_no-unit', $ask('203.0.113.9', 'red', server: $forged)[2]);
        $this->assertSame('_no-unit', $ask('203.0.113.9', 'red', ['download' => ''], $forged, '192.0.2.1')[2]);
        $this->assertSame('red', $ask('192.0.2.1', 'red', server: $forged, proxies: '192.0.2.1')[2]);
        $this->assertSame('_no-unit', $ask('192.0.2.1', 'red', server: ['HTTP_X_FORWARDED_FOR' => '198.18.2.3, 203.0.113.9'], proxies: '192.0.2.1')[2], 'What the visitor has written comes before what the proxy adds.');
    }

    public function test_limit_that_came_while_the_page_was_being_read_counts(): void
    {
        $this->publish(['red', 'blue'], ['networks' => self::NETWORKS, 'chooser' => false]);
        $front = $this->front(['REQUEST_URI' => '/red']);
        $old = $this->store()->current()['release'];
        $this->publish(['red', 'blue'], ['networks' => self::NETWORKS, 'chooser' => false, 'own_network_only' => true]);
        array_map(unlink(...), glob("{$this->pages}/releases/{$old}/*"));

        $this->assertSame([403, '_no-unit'], [$front->answer()[0], $front->answer()[2]]);
    }

    public function test_cookie_is_secure_over_https_also_behind_a_listed_proxy(): void
    {
        $this->publish(['red', 'blue'], ['proxies' => '192.0.2.1']);
        $cookie = fn (array $server): string => $this->front(['REQUEST_URI' => '/red?remember'] + $server, query: ['remember' => ''])->answer()[1]['Set-Cookie'];

        $this->assertStringEndsWith('; Secure', $cookie(['HTTPS' => 'on']));
        $this->assertStringEndsWith('; Secure', $cookie(['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR' => '192.0.2.1']));
        $this->assertStringEndsNotWith('; Secure', $cookie(['HTTP_X_FORWARDED_PROTO' => 'https', 'REMOTE_ADDR' => '192.0.2.2']));
        $this->assertStringEndsNotWith('; Secure', $cookie(['HTTPS' => 'off']));
    }

    public function test_single_unit_needs_no_choice(): void
    {
        $this->publish(['home']);

        foreach ([[[], []], [['choose' => ''], []], [[], ['erbstart-unit' => 'other']]] as [$query, $cookies]) {
            $this->assertSame('home', $this->pageFor(['REMOTE_ADDR' => '203.0.113.9'], $query, $cookies));
        }
    }

    public function test_answer_may_not_be_stored_by_a_common_cache_and_carries_the_security_headers(): void
    {
        $this->publish(['red', 'blue']);

        foreach (['/' => [], '/red' => [], '/red?remember' => ['remember' => '']] as $address => $query) {
            $headers = $this->front(['REQUEST_URI' => $address], $query)->answer()[1];
            $this->assertSame('private, no-cache', $headers['Cache-Control']);
            $this->assertSame(['DENY', 'nosniff', 'same-origin'], [$headers['X-Frame-Options'], $headers['X-Content-Type-Options'], $headers['Referrer-Policy']]);
            $this->assertStringContainsString("default-src 'none'; script-src 'self'; style-src 'self' 'sha256-test'", $headers['Content-Security-Policy']);
            $this->assertStringContainsString("frame-ancestors 'none'", $headers['Content-Security-Policy']);
            $this->assertStringNotContainsString('unsafe', $headers['Content-Security-Policy']);
        }
    }

    public function test_page_can_be_downloaded_only_where_there_is_a_file_of_it(): void
    {
        $this->publish(['red', 'blue'], ['networks' => self::NETWORKS, 'time_zone' => 'Asia/Tokyo'], files: ['red']);
        $download = fn (string $path, array $server = []): ?array => $this->front(['REQUEST_URI' => "{$path}?download"] + $server, query: ['download' => ''], now: strtotime('2027-03-04 20:00 UTC'))->answer();

        foreach (['203.0.113.9', '198.18.2.3', '198.18.20.3'] as $address) {
            [$status, $headers, $html] = $download('/red', ['REMOTE_ADDR' => $address]);
            $this->assertSame([200, 'red_download'], [$status, $html]);
            $this->assertSame('attachment; filename="start-red-2027-03-05.html"', $headers['Content-Disposition'], 'The day is the local one.');
            $this->assertSame('private, no-cache', $headers['Cache-Control']);
        }

        $this->assertNull($download('/blue'), 'It is switched off.');
        $this->assertNull($download('/green'));
        $this->assertSame('_choose', $download('/')[2]);
        $this->assertArrayNotHasKey('Content-Disposition', $download('/')[1]);
        $this->assertNull($download('/red_download'));
        $this->assertArrayNotHasKey('Content-Disposition', $this->front(['REQUEST_URI' => '/red'])->answer()[1]);
    }

    public function test_only_its_own_requests_are_answered(): void
    {
        $this->publish(['red', 'blue']);

        foreach (['/', '/?x=1', '/red', '/RED', '/red?x', '/index.php'] as $address) {
            $this->assertTrue($this->front(['REQUEST_URI' => $address])->isResponsible(), $address);
        }

        foreach (['/admin', '/up', '/green', '/_choose', '/_no-unit', '/map', '/red/', '/red/x', '//red', '/../red', '/red%00', '/'.str_repeat('x', 9000), '', '/red.html', '/releases'] as $address) {
            $front = $this->front(['REQUEST_URI' => $address]);
            $this->assertFalse($front->isResponsible(), $address);
            $this->assertNull($front->answer(), $address);
        }

        $this->assertFalse($this->front(['REQUEST_METHOD' => 'POST'])->isResponsible());
        $this->assertTrue($this->front(['REQUEST_METHOD' => 'HEAD'])->isResponsible());
    }

    public function test_odd_parameters_are_harmless(): void
    {
        $this->publish(['red', 'blue'], ['networks' => self::NETWORKS]);
        $long = str_repeat('x', 100_000);

        foreach ([['x'], [['x']], $long, "\0", "red\0", '../red', '_choose', null] as $value) {
            $this->assertSame('_choose', $this->pageFor([], cookies: ['erbstart-unit' => $value]));
            $this->assertSame('red', $this->pageFor(['REMOTE_ADDR' => '198.18.2.3'], query: ['u' => $value, 'unit' => $value, $long => $value]));
        }

        $this->assertSame('_choose', $this->pageFor([], query: ['choose' => ['x' => ['y']]]));
        $this->assertSame('/red', $this->front(['REQUEST_URI' => '/red'], query: ['remember' => ['x' => 'https://example.com']])->answer()[1]['Location']);
        $this->assertSame('_choose', $this->pageFor(['HTTP_X_FORWARDED_FOR' => $long, 'REMOTE_ADDR' => 'x'], proxies: '*'));
    }

    public function test_pages_are_made_again_when_their_time_has_come(): void
    {
        $this->publish(['red'], ['refresh_at' => self::NOW + 1]);
        $this->assertFalse($this->front()->needsPublishing());
        $this->assertTrue($this->front(now: self::NOW + 1)->needsPublishing());

        $this->publish(['red'], ['refresh_at' => null]);
        $this->assertFalse($this->front(now: self::NOW * 2)->needsPublishing());
        $this->assertTrue($this->front(settings: 'changed')->needsPublishing(), 'The .env file has changed.');
    }

    public function test_after_a_failure_visitors_try_again_once_a_minute(): void
    {
        $this->publish(['red'], ['refresh_at' => self::NOW - 100]);
        touch("{$this->pages}/pending", self::NOW - 59);
        $this->assertFalse($this->front()->needsPublishing(), 'Someone else is at it, or it has just failed.');

        touch("{$this->pages}/pending", self::NOW - 60);
        $this->assertTrue($this->front()->needsPublishing());

        $this->publish(['red']);
        $this->assertTrue($this->front()->needsPublishing(), 'A change was saved, but it is not on the page yet.');
        unlink("{$this->pages}/pending");
        $this->assertFalse($this->front()->needsPublishing());
    }

    public function test_missing_or_damaged_pages_are_noticed(): void
    {
        $this->assertTrue($this->front()->needsPublishing());
        $this->assertNull($this->front()->answer());

        $this->publish(['red']);
        $release = $this->store()->current()['release'];

        foreach (['current' => ['', '../../x', "{$release}\n", 'nothing'], "releases/{$release}/map.json" => ['', '{"units":', '[]', '"x"']] as $file => $contents) {
            $good = file_get_contents("{$this->pages}/{$file}");

            foreach ($contents as $content) {
                file_put_contents("{$this->pages}/{$file}", $content);
                $this->assertTrue($this->front()->needsPublishing(), "{$file}: {$content}");
                $this->assertNull($this->front()->answer(), "{$file}: {$content}");
            }

            file_put_contents("{$this->pages}/{$file}", $good);
        }

        $this->assertNotNull($this->front()->answer());
    }

    public function test_visitor_in_the_middle_of_a_change_gets_the_new_page(): void
    {
        $this->publish(['red']);
        $front = $this->front();
        $old = $this->store()->current()['release'];
        $this->publish(['red']);
        array_map(unlink(...), glob("{$this->pages}/releases/{$old}/*"));

        $this->assertSame('red', $front->answer()[2]);
    }

    /**
     * @param  list<string>  $units
     * @param  list<string>  $files  units that can be downloaded
     */
    private function publish(array $units, array $map = [], array $files = []): void
    {
        $names = [...$units, ...array_map(fn (string $unit): string => "{$unit}_choice", $units), '_choose', '_no-unit', ...array_map(fn (string $unit): string => "{$unit}_download", $files)];
        $this->store()->publish(array_combine($names, $names), $map + ['units' => $units, 'networks' => [], 'refresh_at' => null, 'settings' => 'same', 'proxies' => null, 'style' => 'sha256-test']);
    }

    private function store(): PageStore
    {
        return new PageStore($this->pages);
    }

    private function front(array $server = [], array $query = [], array $cookies = [], ?string $proxies = null, string $settings = 'same', int $now = self::NOW): Front
    {
        return new Front($this->store(), $server + ['REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '203.0.113.9'], $query, $cookies, $proxies, $settings, $now);
    }

    private function pageFor(array $server = [], array $query = [], array $cookies = [], ?string $proxies = null): ?string
    {
        return $this->front($server, $query, $cookies, $proxies)->answer()[2] ?? null;
    }
}
