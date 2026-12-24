<?php

namespace Tests\Feature;

use App\StartPage\Front;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Some containers and hosts let every new file be written by anyone (umask 0). The program does not rely on them.
 */
class FileRightsTest extends TestCase
{
    public function test_nobody_else_can_read_the_database_or_write_any_file_of_the_program(): void
    {
        File::makeDirectory($this->pages);

        foreach (['new', 'existing'] as $case) {
            $database = "{$this->pages}/{$case}.sqlite";

            if ($case === 'existing') {
                touch($database);
                chmod($database, 0666);
            }

            $this->artisanWithoutUmask(['migrate', '--force'], $database);
            $this->assertRights('600', $database);

            // Also when there is nothing to do: an update of the program corrects an earlier installation.
            chmod($database, 0666);
            $this->artisanWithoutUmask(['migrate', '--force'], $database);
            $this->assertRights('600', $database);
        }

        $this->artisanWithoutUmask(['erbstart:publish'], $database);
        $release = file_get_contents("{$this->pages}/ready/current");
        $this->assertRights('644', "{$this->pages}/ready/current");
        $this->assertRights('644', "{$this->pages}/ready/releases/{$release}/".Front::CHOOSER.'.html');
        $this->assertRights('755', "{$this->pages}/ready/releases/{$release}");
    }

    public function test_setup_makes_a_settings_file_that_only_its_owner_can_write(): void
    {
        $command = collect(json_decode((string) file_get_contents(base_path('composer.json')), true)['scripts']['setup'])->sole(fn (string $line): bool => str_contains($line, '.env.example'));
        File::makeDirectory($this->pages);
        copy(base_path('.env.example'), "{$this->pages}/.env.example");
        $php = str_replace('@php', escapeshellarg(PHP_BINARY), $command);

        Process::fromShellCommandline("umask 0; {$php}", $this->pages)->mustRun();
        $this->assertRights('644', "{$this->pages}/.env");
        $this->assertFileEquals("{$this->pages}/.env.example", "{$this->pages}/.env");

        // The settings of an earlier installation stay, only the rights are corrected.
        file_put_contents("{$this->pages}/.env", 'APP_NAME=mine');
        chmod("{$this->pages}/.env", 0666);
        Process::fromShellCommandline("umask 0; {$php}", $this->pages)->mustRun();
        $this->assertRights('644', "{$this->pages}/.env");
        $this->assertSame('APP_NAME=mine', file_get_contents("{$this->pages}/.env"));
    }

    /**
     * @param  list<string>  $arguments
     */
    private function artisanWithoutUmask(array $arguments, string $database): void
    {
        (new Process(['sh', '-c', 'umask 0; exec "$@"', 'sh', PHP_BINARY, 'artisan', ...$arguments], base_path(), ['DB_DATABASE' => $database, 'ERBSTART_PAGES' => "{$this->pages}/ready"]))->mustRun();
    }

    private function assertRights(string $expected, string $path): void
    {
        clearstatcache();
        $this->assertSame($expected, decoct(fileperms($path) & 0777), $path);
    }
}
