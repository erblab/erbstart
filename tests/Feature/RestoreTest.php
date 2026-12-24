<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\StartPage\PageStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\Make;
use Tests\TestCase;

/**
 * Putting back a full backup with erbstart:restore.
 */
class RestoreTest extends TestCase
{
    private string $folder;

    private string $backup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = "{$this->pages}-data";
        File::makeDirectory($this->folder);
        // The settings file of a package goes there; where there is an .env, like on a developer's computer, that is in use.
        $_SERVER['ERBSTART_DATA'] = $this->folder;
        config(['database.connections.sqlite.database' => "{$this->folder}/test.sqlite"]);
        DB::purge();
        $this->artisan('erbstart:update')->assertSuccessful();

        Make::link([Make::unit('one')], ['name' => 'First state']);
        Make::admin(['username' => 'keeper']);
        DB::table('sessions')->insert(['id' => 'old', 'payload' => '', 'last_activity' => time()]);
        $this->artisan('erbstart:backup')->assertSuccessful();
        $this->backup = basename($this->backups()[0]);

        Make::unit('two');
        User::query()->where('username', 'keeper')->update(['name' => 'Second state']);
    }

    protected function tearDown(): void
    {
        $_SERVER['ERBSTART_DATA'] = '/nowhere';
        DB::purge();
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_puts_back_a_backup_by_its_name_and_saves_the_present_state(): void
    {
        $this->artisan('erbstart:restore', ['file' => $this->backup])->expectsOutputToContain("becomes what it was in {$this->backup}")->expectsConfirmation('Do you want to go on?', 'yes')
            ->expectsOutputToContain('The state before it: ')->expectsOutputToContain('The backup is in use.')->assertSuccessful();

        $this->assertSame(['one'], Unit::query()->pluck('slug')->all());
        $this->assertNotSame('Second state', User::query()->where('username', 'keeper')->value('name'));
        $this->assertSame(['one'], app(PageStore::class)->current()['units'], 'The start page follows at once.');
        $this->assertSame(0, DB::table('sessions')->count(), 'Nobody stays logged in from the time of the backup.');
        $this->assertSame('restored_backup', AuditLog::query()->latest('id')->first()->event);
        $this->assertSame(0600, fileperms("{$this->folder}/test.sqlite") & 0777);

        // Back again to the state before it.
        $previous = collect($this->backups())->map(basename(...))->reject($this->backup)->sole();
        $this->artisan('erbstart:restore', ['file' => $previous, '--force' => true])->assertSuccessful();
        $this->assertSame(['one', 'two'], Unit::query()->pluck('slug')->all());
        $this->assertSame('Second state', User::query()->where('username', 'keeper')->value('name'));
    }

    public function test_question_can_be_answered_in_the_language_of_the_installation(): void
    {
        config(['app.locale' => 'hu']);
        app()->setLocale('hu');
        $this->artisan('erbstart:restore', ['file' => $this->backup])->expectsConfirmation('Folytatod?', 'yes')->expectsOutputToContain('A mentés visszaállt.')->assertSuccessful();
    }

    public function test_without_a_name_it_offers_the_ones_there_are(): void
    {
        $this->artisan('erbstart:restore', ['--no-interaction' => true])->expectsOutputToContain($this->backup)->assertFailed();
        $this->artisan('erbstart:restore', ['--force' => true])->expectsQuestion('Which one?', $this->backup)->assertSuccessful();
        $this->assertSame(1, Unit::count());

        File::deleteDirectory("{$this->folder}/backups");
        $this->artisan('erbstart:restore')->expectsOutputToContain('There is no backup in')->assertFailed();
    }

    public function test_nothing_happens_without_a_yes(): void
    {
        $this->artisan('erbstart:restore', ['file' => $this->backup, '--no-interaction' => true])->expectsOutputToContain('Nothing was changed.')->assertFailed();
        $this->artisan('erbstart:restore', ['file' => $this->backup])->expectsConfirmation('Do you want to go on?', 'no')->assertFailed();

        $this->assertSame([2, 1], [Unit::count(), count($this->backups())]);
    }

    public function test_what_is_not_a_good_backup_is_refused(): void
    {
        file_put_contents("{$this->folder}/text.sqlite", 'Not a database at all');
        new \PDO("sqlite:{$this->folder}/other.sqlite")->exec('CREATE TABLE something (id)');
        copy($this->backups()[0], "{$this->folder}/newer.sqlite");
        new \PDO("sqlite:{$this->folder}/newer.sqlite")->exec("INSERT INTO migrations (migration, batch) VALUES ('2030_01_01_000001_x', 9)");
        copy($this->backups()[0], "{$this->folder}/damaged.sqlite");
        $file = fopen("{$this->folder}/damaged.sqlite", 'r+');
        fseek($file, 4096 * 3);
        fwrite($file, str_repeat("\xff", 4096 * 6));
        fclose($file);

        foreach (['missing' => 'There is no such file', 'text' => 'not a full backup', 'other' => 'not a full backup', 'newer' => 'newer version', 'damaged' => 'is '] as $name => $message) {
            $this->artisan('erbstart:restore', ['file' => "{$this->folder}/{$name}.sqlite", '--force' => true])->expectsOutputToContain($message)->assertFailed();
            $this->assertSame(2, Unit::count(), $name);
        }

        $this->assertCount(1, $this->backups());
    }

    public function test_backup_of_an_earlier_version_is_brought_to_this_one(): void
    {
        $file = "{$this->folder}/backups/{$this->backup}";
        $copy = new \PDO("sqlite:{$file}");
        $copy->exec("ALTER TABLE settings DROP COLUMN logo_text; ALTER TABLE settings DROP COLUMN logo_subtext; DELETE FROM migrations WHERE migration LIKE '%add_logo_text%';"
            .implode('', array_map(fn (string $column): string => "ALTER TABLE settings DROP COLUMN {$column};", ['chooser_enabled', 'chooser_title', 'chooser_text', 'no_unit_title', 'no_unit_text', 'own_network_only']))
            ."DELETE FROM migrations WHERE migration LIKE '%add_choosing%';"
            ."ALTER TABLE units DROP COLUMN icon; ALTER TABLE units DROP COLUMN description; DELETE FROM migrations WHERE migration LIKE '%add_icon_and_description%'");
        $copy = null;

        $this->artisan('erbstart:restore', ['file' => $this->backup, '--force' => true])->assertSuccessful();

        $this->assertSame(1, Unit::count());
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('settings', 'logo_text'));
        $this->assertSame([true, null], array_values(Setting::current()->only(['chooser_enabled', 'no_unit_title'])), 'It goes on working as before.');
        $this->assertSame(['Unit one', null, null], array_values(Unit::sole()->only(['name', 'icon', 'description'])));
    }

    public function test_damaged_or_missing_database_is_no_obstacle(): void
    {
        DB::purge();
        array_map(unlink(...), glob("{$this->folder}/test.sqlite*"));
        file_put_contents("{$this->folder}/test.sqlite", str_repeat('garbage', 1000));

        $this->artisan('erbstart:restore', ['file' => $this->backup, '--force' => true])->expectsOutputToContain('damaged')->assertSuccessful();
        $this->assertSame(1, Unit::count());
        $this->assertStringStartsWith('garbage', (string) file_get_contents(glob("{$this->folder}/test.sqlite.damaged-*")[0]), 'What was there is only put aside.');

        DB::purge();
        array_map(unlink(...), glob("{$this->folder}/test.sqlite*"));
        $this->artisan('erbstart:restore', ['file' => $this->backup, '--force' => true])->assertSuccessful();
        $this->assertSame(1, Unit::count());
    }

    public function test_if_it_does_not_succeed_the_present_state_stays(): void
    {
        // The present state cannot be saved.
        File::moveDirectory("{$this->folder}/backups", "{$this->folder}/elsewhere");
        touch("{$this->folder}/backups");
        $this->artisan('erbstart:restore', ['file' => "{$this->folder}/elsewhere/{$this->backup}", '--force' => true])->expectsOutputToContain('could not be put back')->assertFailed();
        $this->assertSame(2, Unit::count());

        // The backup is of an earlier version, and cannot be brought to this one.
        unlink("{$this->folder}/backups");
        new \PDO("sqlite:{$this->folder}/elsewhere/{$this->backup}")->exec("DELETE FROM migrations WHERE migration LIKE '%add_logo_text%'");
        $this->artisan('erbstart:restore', ['file' => "{$this->folder}/elsewhere/{$this->backup}", '--force' => true])->expectsOutputToContain('could not be put back')->assertFailed();
        $this->assertSame(['one', 'two'], Unit::query()->pluck('slug')->all());
        $this->assertSame('Second state', User::query()->where('username', 'keeper')->value('name'));
    }

    /**
     * @return list<string>
     */
    private function backups(): array
    {
        return glob("{$this->folder}/backups/*.sqlite") ?: [];
    }
}
