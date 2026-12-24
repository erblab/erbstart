<?php

namespace Tests\Feature;

use App\StartPage\PageStore;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The real public/index.php in a web server of its own, with a database file of its own.
 */
class EntryFileTest extends TestCase
{
    private string $folder;

    private string $address;

    /** @var list<Process> */
    private array $servers = [];

    /** A filled database and its pages, made once and copied for every test. */
    private static ?string $pattern = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = "{$this->pages}-server";
        self::$pattern ??= $this->makePattern();
        File::copyDirectory(self::$pattern, $this->folder);
        File::moveDirectory("{$this->folder}/pages", $this->pages);
    }

    private function makePattern(): string
    {
        $pattern = "{$this->pages}-pattern";
        File::makeDirectory($pattern);
        touch("{$pattern}/test.sqlite");

        foreach ([['migrate', '--force'], ['erbstart:sample-legacy', "{$pattern}/sample.json"], ['erbstart:import-legacy', "{$pattern}/sample.json", '--save']] as $arguments) {
            (new Process([PHP_BINARY, 'artisan', ...$arguments], base_path(), ['DB_DATABASE' => "{$pattern}/test.sqlite", 'ERBSTART_PAGES' => "{$pattern}/pages"] + $this->environment()))->mustRun();
        }

        return $pattern;
    }

    public static function tearDownAfterClass(): void
    {
        (new Filesystem)->deleteDirectory((string) self::$pattern);
        self::$pattern = null;

        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        array_map(fn (Process $server) => $server->stop(0), $this->servers);
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_visitors_get_the_page_of_their_unit_over_the_web(): void
    {
        $this->serve(base_path());

        [$status, $headers, $html] = $this->fetch('/', '192.0.2.44');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('Red workshop', $html);
        $this->assertStringContainsString('Drawings', $html);
        $this->assertSame('private, no-cache', $headers['cache-control']);
        $this->assertStringContainsString("default-src 'none'", $headers['content-security-policy']);
        $this->assertArrayNotHasKey('set-cookie', $headers, 'The start page needs no session.');
        $this->assertArrayNotHasKey('x-powered-by', $headers);

        $this->assertStringContainsString('Blue warehouse', $this->fetch('/', '203.0.113.7')[2]);
        $this->assertStringContainsString('class="chooser"', $this->fetch('/', '198.19.9.9')[2]);
        $this->assertStringContainsString('Green garden', $this->fetch('/green', '198.19.9.9')[2]);
        $this->assertSame(['/bw', 303], [$this->fetch('/bw?remember', '198.19.9.9')[1]['location'], $this->fetch('/bw?remember', '198.19.9.9')[0]]);
        $this->assertSame([200, ''], [$this->fetch('/', '192.0.2.44', 'HEAD')[0], $this->fetch('/', '192.0.2.44', 'HEAD')[2]]);
        $this->assertSame(404, $this->fetch('/nothing', '192.0.2.44')[0]);
        [$status, $headers] = $this->fetch('/admin/login', '192.0.2.44');
        $this->assertSame(200, $status);
        $this->assertArrayNotHasKey('x-powered-by', $headers, 'Not even where php.ini would tell the version of PHP.');
        $this->assertSame(405, $this->fetch('/', '192.0.2.44', 'POST')[0]);
    }

    public function test_page_can_be_downloaded_as_a_file_where_it_is_switched_on(): void
    {
        $this->serve(base_path());

        [$status, $headers, $html] = $this->fetch('/rw?download', '198.19.9.9');
        $this->assertSame(200, $status);
        $this->assertStringStartsWith('attachment; filename="start-rw-', $headers['content-disposition']);
        $this->assertStringContainsString('Red workshop', $html);
        $this->assertStringContainsString('data:font/woff2', $html);

        $this->database("UPDATE units SET download_enabled = 0 WHERE slug = 'rw'");
        $this->editMap(['refresh_at' => 1]);
        $this->assertSame([404, 404, 200, 200], array_map(fn (string $path): int => $this->fetch($path, '198.19.9.9')[0], ['/rw?download', '/rw?download=1&x', '/rw', '/green?download']));
        $this->assertStringNotContainsString('?download', $this->fetch('/rw', '198.19.9.9')[2]);
        $this->assertStringContainsString('?download', $this->fetch('/green', '198.19.9.9')[2]);
    }

    /**
     * Only these few files are there: no framework, no packages, no database, no settings.
     */
    public function test_page_appears_without_the_framework_the_packages_and_the_database(): void
    {
        foreach (['public/index.php', 'app/Support/Network.php', 'app/Support/Places.php', 'app/StartPage/Front.php', 'app/StartPage/PageStore.php', 'app/StartPage/VisitorAddress.php'] as $file) {
            File::ensureDirectoryExists(dirname("{$this->folder}/bare/{$file}"));
            copy(base_path($file), "{$this->folder}/bare/{$file}");
        }

        // As if .env had not changed: nothing has to be published, so the framework is not even looked for.
        $this->editMap(['settings' => null]);
        unlink("{$this->folder}/test.sqlite");
        $this->serve("{$this->folder}/bare");
        $this->assertServesRed();
        $this->assertFileDoesNotExist("{$this->pages}/pending");

        // Now publishing would be due, and there is nothing to do it with. The endings below cannot be caught.
        foreach ([null, '<?php exit(1);', '<?php str_repeat("x", PHP_INT_MAX - 100);', '<?php http_response_code(500); echo "half a page"; undefined_function();'] as $framework) {
            File::ensureDirectoryExists("{$this->folder}/bare/vendor");
            $framework && file_put_contents("{$this->folder}/bare/vendor/autoload.php", $framework);
            $this->editMap(['refresh_at' => 1]);
            $this->assertServesRed();
        }
    }

    #[DataProvider('failures')]
    public function test_previous_page_stays_when_the_visitor_cannot_refresh_it(\Closure $spoil): void
    {
        $this->editMap(['refresh_at' => 1]);
        $this->serve(base_path());
        $spoil("{$this->folder}/test.sqlite");

        $this->assertServesRed();
        $this->assertServesRed();
        $this->assertGreaterThan(time() - 30, (new PageStore($this->pages))->pendingSince() ?? time());
    }

    public static function failures(): array
    {
        return [
            'the database is gone' => [fn (string $file) => rename($file, "{$file}.moved")],
            'the database is empty' => [fn (string $file) => file_put_contents($file, '')],
            'the database is damaged' => [fn (string $file) => file_put_contents($file, str_repeat('x', 5000))],
            'a table is missing' => [fn (string $file) => (new \PDO("sqlite:{$file}"))->exec('DROP TABLE messages')],
            'faulty data' => [fn (string $file) => (new \PDO("sqlite:{$file}"))->exec("UPDATE settings SET primary_color = 'x'")],
        ];
    }

    public function test_first_visitor_after_the_change_of_a_message_gets_the_new_page(): void
    {
        $this->serve(base_path());
        $this->database("INSERT INTO messages (title, severity, starts_on, ends_on, is_active, is_shared) VALUES ('Fresh message', 'info', '2020-01-01', '2099-01-01', 1, 1)");
        $this->assertStringNotContainsString('Fresh message', $this->fetch('/', '192.0.2.44')[2]);

        $this->editMap(['refresh_at' => time() - 1]);
        $html = $this->fetch('/', '192.0.2.44')[2];
        $this->assertStringContainsString('Fresh message', $html);
        $this->assertStringContainsString('Drawings', $html);
        $this->assertGreaterThan(time(), (new PageStore($this->pages))->current()['refresh_at']);

        $this->database("DELETE FROM messages WHERE title = 'Fresh message'");
        $this->assertStringContainsString('Fresh message', $this->fetch('/', '192.0.2.44')[2], 'Until the next change nobody turns to the database.');
    }

    public function test_missing_pages_are_made_on_the_first_visit_whichever_address_that_is(): void
    {
        $this->serve(base_path());

        foreach (['/' => 200, '/rw' => 200, '/nothing' => 404, '/admin/login' => 200] as $path => $status) {
            File::deleteDirectory($this->pages);
            $answer = $this->fetch($path, '192.0.2.44');
            $this->assertSame($status, $answer[0], $path);
            $this->assertSame(in_array($path, ['/', '/rw'], true), str_contains($answer[2], 'Red workshop'), $path);
        }
    }

    public function test_without_any_page_the_error_reveals_nothing(): void
    {
        File::deleteDirectory($this->pages);
        unlink("{$this->folder}/test.sqlite");
        $this->serve(base_path());

        foreach (['/', '/?u[]=x', '/red', '/red?remember[]=x'] as $path) {
            [$status, , $html] = $this->fetch($path, '192.0.2.44');
            $this->assertContains($status, [404, 503], $path);
            $this->assertRevealsNothing($html, $path);
        }
    }

    public function test_odd_requests_reveal_nothing(): void
    {
        $this->serve(base_path());
        $long = str_repeat('x', 6000);

        foreach (['/?u[]=x', '/?c[]=x', '/?choose[]=x&choose[a][b]=y', '/?remember[]=x', "/?{$long}={$long}", '/?%00=%00&a=%FF%FE', '/rw?remember[]=https://example.com', "/{$long}", '/%00', '/%FF', '/rw%00', '/rw/', '/..%2f..%2f.env', '/current', '/releases', '/map.json', '/_choose'] as $path) {
            foreach ([[], ['Cookie: erbstart-unit[]=x'], ["Cookie: erbstart-unit={$long}"], ['Cookie: erbstart-unit=..%2f..%2f.env', "X-Forwarded-For: <script>,{$long}"]] as $headers) {
                [$status, , $html] = $this->fetch($path, null, 'GET', $headers);
                $this->assertContains($status, [200, 303, 404, 400], substr($path, 0, 60));
                $this->assertRevealsNothing($html, substr($path, 0, 60));
            }
        }
    }

    private function assertServesRed(): void
    {
        [$status, $headers, $html] = $this->fetch('/', '192.0.2.44');
        $this->assertSame(200, $status);
        $this->assertStringStartsWith('<!DOCTYPE html>', $html);
        $this->assertStringEndsWith("</html>\n", $html);
        $this->assertStringContainsString('Red workshop', $html);
        $this->assertStringStartsWith('text/html', $headers['content-type']);
    }

    private function assertRevealsNothing(string $html, string $where): void
    {
        foreach ([base_path(), $this->folder, $this->pages, '/var/', 'vendor/', 'SQLSTATE', 'Stack trace', 'Exception', 'Warning', 'Fatal', '.php'] as $detail) {
            $this->assertStringNotContainsString($detail, $html, "{$where}: {$detail}");
        }
    }

    /**
     * @return array<string, string>
     */
    private function environment(): array
    {
        return ['APP_ENV' => 'production', 'APP_KEY' => config('app.key'), 'APP_DEBUG' => 'false', 'APP_LOCALE' => 'en', 'DB_DATABASE' => "{$this->folder}/test.sqlite", 'ERBSTART_PAGES' => $this->pages,
            'TRUSTED_PROXIES' => '127.0.0.1', 'LOG_CHANNEL' => 'null', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array'];
    }

    private function serve(string $root): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->address = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->servers[] = $server = new Process([PHP_BINARY, '-d', 'display_errors=0', '-d', 'expose_php=1', '-S', $this->address, "{$root}/public/index.php"], $root, $this->environment());
        $server->start();

        for ($wait = 0; $wait < 200 && ! @fsockopen(...explode(':', $this->address)); $wait++) {
            usleep(20_000);
        }
    }

    /**
     * @param  ?string  $visitor  the address of the visitor, as told by a listed proxy
     * @return array{int, array<string, string>, string}
     */
    private function fetch(string $path, ?string $visitor, string $method = 'GET', array $headers = []): array
    {
        $request = curl_init("http://{$this->address}{$path}");
        $received = [];
        curl_setopt_array($request, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_PATH_AS_IS => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_HTTPHEADER => [...$headers, ...($visitor ? ["X-Forwarded-For: {$visitor}"] : [])],
            CURLOPT_HEADERFUNCTION => function ($request, string $line) use (&$received): int {
                str_contains($line, ':') && $received[strtolower(strstr($line, ':', true))] = trim(substr(strstr($line, ':'), 1));

                return strlen($line);
            },
        ]);
        $body = (string) curl_exec($request);

        return [curl_getinfo($request, CURLINFO_RESPONSE_CODE), $received, $body];
    }

    /**
     * Past the program, so that nothing is published.
     */
    private function database(string $sql): void
    {
        (new \PDO("sqlite:{$this->folder}/test.sqlite"))->exec($sql);
    }

    private function editMap(array $changes): void
    {
        $file = "{$this->pages}/releases/".(new PageStore($this->pages))->current()['release'].'/map.json';
        file_put_contents($file, json_encode($changes + json_decode(file_get_contents($file), true)));
    }
}
