<?php

namespace Tests\Feature;

use App\Console\ProgramCommand;
use App\Http\Middleware\CloseWhileUpdating;
use App\Models\Setting;
use App\Rules\Picture;
use App\StartPage\PageStore;
use App\StartPage\Publisher;
use App\Support\DatabaseState;
use App\Support\Languages;
use App\Support\Places;
use App\Support\SettingsFile;
use App\Support\Version;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\Make;
use Tests\Support\Pictures;
use Tests\TestCase;

/**
 * Installing and updating with erbstart:update, with a database in a real file. What a new version would bring is played
 * by steps in a folder of their own.
 */
class UpdateTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = "{$this->pages}-data";
        File::makeDirectory("{$this->folder}/steps", recursive: true);
        // The settings file of a package goes there; where there is an .env, like on a developer's computer, that is in use.
        $_SERVER['ERBSTART_DATA'] = $this->folder;
        config(['database.connections.sqlite.database' => "{$this->folder}/test.sqlite"]);
        DB::purge();
        app('migrator')->path("{$this->folder}/steps");
    }

    protected function tearDown(): void
    {
        $_SERVER['ERBSTART_DATA'] = '/nowhere';
        DB::purge();
        chmod($this->folder, 0755);
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_installs_into_an_empty_folder_and_can_be_run_again(): void
    {
        foreach (['first', 'again'] as $time) {
            $this->artisan('erbstart:update')->expectsOutputToContain('erbstart '.Version::current().' is ready.')->assertSuccessful();
            $this->assertSame(0, DB::table('users')->count(), $time);
        }

        $this->assertSame(0600, fileperms("{$this->folder}/test.sqlite") & 0777);
        $this->assertNotNull(app(PageStore::class)->current());
        $this->assertFileExists(Places::settings(base_path()));
        $this->assertSame([], $this->backups(), 'A new installation has nothing to save, and nothing has changed since.');
        // A backup of another computer goes in there, perhaps before this one has made any.
        $this->assertDirectoryExists("{$this->folder}/backups");
        $this->assertSame(0700, fileperms("{$this->folder}/backups") & 0777);
    }

    public function test_interrupted_installation_can_be_finished(): void
    {
        touch("{$this->folder}/test.sqlite");
        DB::statement('PRAGMA journal_mode = WAL');
        $this->assertGreaterThan(0, filesize("{$this->folder}/test.sqlite"));

        $this->artisan('erbstart:update')->assertSuccessful();
    }

    public function test_update_makes_a_backup_first_and_keeps_everything(): void
    {
        $before = $this->install();
        // Both kinds of step: a new column, and a table made again, on which others depend.
        $this->step('2027_01_01_000001_a', "Schema::table('units', fn (Blueprint \$table) => \$table->string('colour')->default('red'));");
        $this->step('2027_01_01_000002_b', "Schema::table('units', fn (Blueprint \$table) => \$table->text('name')->nullable()->change());");

        $this->artisan('erbstart:update')->expectsOutputToContain('Backup: ')->assertSuccessful();

        $this->assertSame('red', DB::table('units')->value('colour'));
        $this->assertSame($before, $this->content(), 'Nothing is lost or changed: links, assignments, users, logo.');
        $this->assertSame(1, DB::scalar('PRAGMA foreign_keys'));
        $this->assertCount(1, $this->backups());
        $this->assertSame($before, $this->content($this->backups()[0]));
        $this->assertFalse(self::hasColumn($this->backups()[0], 'colour'), 'The backup is from before the update.');

        $this->artisan('erbstart:update')->assertSuccessful();
        $this->assertCount(1, $this->backups(), 'Starting the same version again makes no more of them.');
    }

    public function test_new_version_makes_a_backup_even_if_the_database_stays_the_same(): void
    {
        $this->install();
        file_put_contents("{$this->folder}/version", '0.0.0-earlier');

        $this->artisan('erbstart:update')->assertSuccessful();

        $this->assertCount(1, $this->backups());
        $this->assertSame(Version::current(), file_get_contents("{$this->folder}/version"));
    }

    public function test_without_a_backup_nothing_is_changed(): void
    {
        $before = $this->install();
        $this->step('2027_01_01_000001_a', "Schema::table('units', fn (Blueprint \$table) => \$table->string('colour')->default('red'));");
        // A file where the folder would be.
        rmdir("{$this->folder}/backups");
        touch("{$this->folder}/backups");

        $this->artisan('erbstart:update')->expectsOutputToContain('The backup could not be made, so nothing was changed.')->assertFailed();

        $this->assertFalse(self::hasColumn("{$this->folder}/test.sqlite", 'colour'));
        $this->assertSame($before, $this->content());
        $this->assertEditorIsClosedButTheStartPageIsThere();
    }

    public function test_failed_update_leaves_the_database_as_it_was(): void
    {
        $before = $this->install();
        $steps = DB::table('migrations')->count();
        $this->step('2027_01_01_000001_a', "Schema::table('units', fn (Blueprint \$table) => \$table->string('colour')->default('red')); DB::table('links')->delete();");
        $this->step('2027_01_01_000002_b', "throw new RuntimeException('spoiled step');");

        $this->artisan('erbstart:update')
            ->expectsOutputToContain('The database could not be updated. It is the same as before.')
            ->expectsOutputToContain('spoiled step')
            ->assertFailed();

        $this->assertFalse(self::hasColumn("{$this->folder}/test.sqlite", 'colour'), 'The step before the faulty one is taken back too.');
        $this->assertSame([$before, $steps], [$this->content(), DB::table('migrations')->count()]);
        $this->assertSame(1, DB::scalar('PRAGMA foreign_keys'));
        $this->assertCount(1, $this->backups());
        $this->assertEditorIsClosedButTheStartPageIsThere();

        // The corrected version goes through, and the editor is open again.
        array_map(unlink(...), glob("{$this->folder}/steps/*"));
        $this->step('2027_01_01_000003_c', "Schema::table('units', fn (Blueprint \$table) => \$table->string('colour')->default('red'));");
        $this->artisan('erbstart:update')->assertSuccessful();
        $this->get('/admin/login')->assertOk();
        $this->assertSame($before, $this->content());
    }

    public function test_step_that_leaves_loose_ends_is_taken_back(): void
    {
        $before = $this->install();
        $this->step('2027_01_01_000001_a', "DB::table('units')->delete();");

        $this->artisan('erbstart:update')->expectsOutputToContain('update/references')->assertFailed();

        $this->assertSame($before, $this->content());
    }

    public function test_database_of_a_newer_version_is_not_touched(): void
    {
        $this->install();
        DB::table('migrations')->insert(['migration' => '2030_01_01_000001_from_the_future', 'batch' => 2]);
        $before = $this->content();

        $this->artisan('erbstart:update')->expectsOutputToContain('made by a newer version')->assertFailed();

        $this->assertSame($before, $this->content());
        $this->assertEditorIsClosedButTheStartPageIsThere();
    }

    public function test_folder_that_cannot_be_written_is_told_in_plain_words(): void
    {
        chmod($this->folder, 0555);
        $user = posix_getpwuid(posix_geteuid())['name'];
        $this->artisan('erbstart:update')->expectsOutputToContain("It has to belong to the user {$user} (".posix_geteuid().').')->assertFailed();
        chmod($this->folder, 0755);

        config(['database.connections.sqlite.database' => "{$this->folder}/nowhere/test.sqlite"]);
        $this->artisan('erbstart:update')->expectsOutputToContain("{$this->folder}/nowhere is missing")->assertFailed();
    }

    public function test_every_installation_gets_a_key_of_its_own_that_nobody_else_can_read(): void
    {
        $files = ["{$this->folder}/one.env", "{$this->folder}/two.env"];
        $this->assertSame([true, true], array_map(SettingsFile::make(...), $files));

        $keys = array_map(fn (string $file): string => preg_match('/^APP_KEY=base64:(.+)$/m', (string) file_get_contents($file), $match) ? $match[1] : '', $files);
        $this->assertSame([32, 32], array_map(fn (string $key): int => strlen((string) base64_decode($key, true)), $keys));
        $this->assertNotSame($keys[0], $keys[1]);
        $this->assertSame(0600, fileperms($files[0]) & 0777);
        // Nothing else is set in it, so the defaults of a later version, and the variables of the container, count.
        $this->assertCount(1, array_filter(file($files[0]) ?: [], fn (string $line): bool => preg_match('/^[^#\s]/', $line) === 1));

        file_put_contents($files[0], 'APP_KEY=mine');
        $this->assertFalse(SettingsFile::make($files[0]));
        $this->assertSame('APP_KEY=mine', file_get_contents($files[0]));

        $this->assertStringContainsString("APP_KEY=\n", (string) file_get_contents(base_path('settings.example.env')), 'No key in the package.');
    }

    public function test_settings_pages_and_languages_are_with_the_data(): void
    {
        $previous = [$_SERVER['ERBSTART_DATA'], $_SERVER['ERBSTART_PAGES']];
        $ofContainer = getenv('ERBSTART_PAGES');
        putenv('ERBSTART_PAGES');

        try {
            [$_SERVER['ERBSTART_DATA'], $_SERVER['ERBSTART_PAGES']] = ['/srv/links', ''];
            $this->assertSame(['/srv/links', '/srv/links/pages', '/srv/links/settings.env'], [Places::data(), Places::pages(), Places::settings($this->folder)]);

            touch("{$this->folder}/.env");
            $this->assertSame("{$this->folder}/.env", Places::settings($this->folder), 'Run from its source, the program goes on using this one.');

            unset($_SERVER['ERBSTART_DATA']);
            $this->assertSame(getenv('ERBSTART_DATA') ?: '/var/lib/erbstart', Places::data());
        } finally {
            [$_SERVER['ERBSTART_DATA'], $_SERVER['ERBSTART_PAGES']] = $previous;
            putenv($ofContainer === false ? 'ERBSTART_PAGES' : "ERBSTART_PAGES={$ofContainer}");
        }

        File::makeDirectory("{$this->folder}/lang");
        file_put_contents("{$this->folder}/lang/de.json", '{"Links": "Verweise"}');
        config(['erbstart.languages' => "{$this->folder}/lang"]);
        $this->assertContains('de', Languages::available());
        app('translator')->addJsonPath("{$this->folder}/lang");
        $this->assertSame(['Verweise', 'Units'], [__('Links', locale: 'de'), __('Units', locale: 'de')]);

        // A spoiled file of a language that the program has too would stop it.
        file_put_contents("{$this->folder}/lang/hu.json", '{');
        $this->assertNotContains('hu', Languages::available());
    }

    public function test_version_tells_if_it_is_not_a_released_one(): void
    {
        file_put_contents("{$this->folder}/VERSION", "1.2.3\n");
        $this->assertSame('1.2.3', Version::in($this->folder));
        touch("{$this->folder}/.git");
        $this->assertSame('1.2.3-dev', Version::in($this->folder));

        $this->install();
        $this->get('/')->assertDontSee(Version::current());
        $this->get('/admin/login')->assertOk()->assertDontSee(Version::current());
        $this->actingAs(Make::admin())->get('/admin/links')->assertSee('erbstart '.Version::current());
    }

    public function test_commands_are_not_run_as_root_unless_the_data_is_of_root_too(): void
    {
        $owner = posix_geteuid();
        $this->assertSame(posix_getpwuid($owner)['name'], ProgramCommand::rightUser(0, $owner));
        $this->assertNull(ProgramCommand::rightUser(0, 0));
        $this->assertNull(ProgramCommand::rightUser($owner, $owner));

        foreach (Artisan::all() as $name => $command) {
            if (str_starts_with($name, 'erbstart:')) {
                $this->assertInstanceOf(ProgramCommand::class, $command);
            }
        }
    }

    /**
     * An installation with some content.
     *
     * @return array<string, mixed>
     */
    private function install(): array
    {
        $this->artisan('erbstart:update')->assertSuccessful();
        Make::link([Make::unit('one', '198.18.2.0/24')], ['name' => 'Árvíztűrő']);
        Make::admin(['username' => 'keeper']);
        Setting::current()->update(['logo' => Picture::address(Pictures::png())]);

        return $this->content();
    }

    private function step(string $name, string $code): void
    {
        file_put_contents("{$this->folder}/steps/{$name}.php", "<?php use Illuminate\\Database\\Migrations\\Migration; use Illuminate\\Database\\Schema\\Blueprint; use Illuminate\\Support\\Facades\\DB; use Illuminate\\Support\\Facades\\Schema;
            return new class extends Migration { public function up(): void { {$code} } };");
    }

    /**
     * @return array<string, mixed> every row that somebody has put in
     */
    private function content(?string $file = null): array
    {
        $database = new \PDO('sqlite:'.($file ?? "{$this->folder}/test.sqlite"));
        $content = [];

        foreach (['units', 'unit_networks', 'categories', 'links', 'link_unit', 'users', 'settings', 'audit_logs'] as $table) {
            $content[$table] = array_map(fn (array $row): array => array_diff_key($row, ['colour' => null]), $database->query("SELECT * FROM {$table}")->fetchAll(\PDO::FETCH_ASSOC));
        }

        $this->assertNotSame([], $content['link_unit']);

        return $content;
    }

    private static function hasColumn(string $file, string $column): bool
    {
        return (int) (new \PDO("sqlite:{$file}"))->query("SELECT count(*) FROM pragma_table_info('units') WHERE name = '{$column}'")->fetchColumn() === 1;
    }

    /**
     * @return list<string>
     */
    private function backups(): array
    {
        return glob("{$this->folder}/backups/*.sqlite") ?: [];
    }

    private function assertEditorIsClosedButTheStartPageIsThere(): void
    {
        $this->assertFalse(app(DatabaseState::class)->fits());
        $release = app(PageStore::class)->current()['release'];
        $this->assertStringContainsString('Árvíztűrő', (string) app(PageStore::class)->page($release, 'one'));

        $answer = $this->get('/admin/login')->assertStatus(503)->assertSee('The editor is closed for now')->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringNotContainsString($this->folder, (string) $answer->getContent());
        $this->post('/livewire/update')->assertStatus(503);
        $this->assertContains(CloseWhileUpdating::class, (fn (): array => $this->middleware)->call(app(Kernel::class)));

        // Not even a visitor's request makes pages from a database of another version.
        app(Publisher::class)->refresh();
        $this->assertSame($release, app(PageStore::class)->current()['release']);
        $this->artisan('erbstart:publish')->expectsOutputToContain('php artisan erbstart:update')->assertFailed();
    }
}
