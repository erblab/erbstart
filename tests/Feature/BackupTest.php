<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Unit;
use App\Rules\Picture;
use App\Support\Backup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\Make;
use Tests\Support\Pictures;
use Tests\TestCase;

/**
 * The full copy of the database, with a database in a real file.
 */
class BackupTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = "{$this->pages}-data";
        File::makeDirectory($this->folder);
        touch("{$this->folder}/test.sqlite");
        config(['database.connections.sqlite.database' => "{$this->folder}/test.sqlite"]);
        DB::purge();
        Artisan::call('migrate', ['--force' => true]);

        Make::link([Make::unit('one', '198.18.2.0/24')], ['name' => 'Árvíztűrő']);
        Make::admin(['username' => 'keeper']);
        Setting::current()->update(['logo' => Picture::address(Pictures::png())]);
    }

    protected function tearDown(): void
    {
        DB::purge();
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_command_makes_a_whole_copy_next_to_the_database_that_nobody_else_can_read(): void
    {
        $this->artisan('erbstart:backup')->expectsOutputToContain('The backup is ready')->assertSuccessful();
        $this->artisan('erbstart:backup')->assertSuccessful();

        $files = glob("{$this->folder}/backups/erbstart-*.sqlite");
        $this->assertCount(2, $files, 'The second one does not overwrite the first, not even in the same second.');
        $this->assertSame([0700, 0600], [fileperms("{$this->folder}/backups") & 0777, fileperms($files[0]) & 0777]);

        // Row by row the same, with the users, the log and the logo.
        foreach (collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"))->pluck('name') as $table) {
            $rows = (new \PDO("sqlite:{$files[0]}"))->query("SELECT * FROM {$table}")->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertEquals(DB::table($table)->get()->map(fn (object $row): array => (array) $row)->all(), $rows, $table);
        }
    }

    public function test_putting_it_back_brings_everything_back(): void
    {
        $file = app(Backup::class)->make("{$this->folder}/copy.sqlite");
        $before = DB::table('links')->get()->all();
        Unit::query()->firstOrFail()->delete();
        Setting::current()->update(['logo' => null, 'title' => 'Spoiled']);

        // The way the README tells.
        $this->assertTrue((new \SQLite3($file))->backup(new \SQLite3("{$this->folder}/test.sqlite")));
        DB::purge();

        $this->assertEquals($before, DB::table('links')->get()->all());
        $this->assertSame(['erbstart', Picture::address(Pictures::png()), 1], [Setting::current()->title, Setting::current()->logo, Unit::count()]);
    }

    public function test_existing_file_is_not_overwritten_and_a_failed_one_is_not_left_there(): void
    {
        file_put_contents("{$this->folder}/mine.txt", 'important');
        $this->artisan('erbstart:backup', ['file' => "{$this->folder}/mine.txt"])->expectsOutputToContain('already exists')->assertFailed();
        $this->assertSame('important', file_get_contents("{$this->folder}/mine.txt"));

        $this->artisan('erbstart:backup', ['file' => "{$this->folder}/nowhere/x.sqlite"])->expectsOutputToContain('could not be made')->assertFailed();

        // Even called directly it does not touch what is there.
        try {
            app(Backup::class)->make("{$this->folder}/mine.txt");
            $this->fail('It has overwritten a file.');
        } catch (\RuntimeException) {
            $this->assertSame('important', file_get_contents("{$this->folder}/mine.txt"));
        }

        // In the middle of a transaction the copy would not have what the user sees.
        DB::beginTransaction();
        $this->artisan('erbstart:backup')->assertFailed();
        DB::rollBack();
        $this->assertSame([], glob("{$this->folder}/backups/*"));
    }
}
