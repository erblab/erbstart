<?php

namespace App\Console\Commands;

use App\Console\ProgramCommand;
use App\StartPage\Publisher;
use App\Support\Backup;
use App\Support\DatabaseState;
use App\Support\Places;
use App\Support\SettingsFile;
use App\Support\Updater;
use App\Support\Version;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Installing and updating are the same command, and it can be run at any time: it does what is still missing. The
 * container runs it at every start.
 */
class UpdateProgram extends ProgramCommand
{
    protected $signature = 'erbstart:update';

    public function __construct()
    {
        $this->description = __('Install or update: makes a backup, brings the database to this version and makes the start pages again');

        parent::__construct();
    }

    public function handle(DatabaseState $state, Backup $backup, Updater $updater, Publisher $publisher): int
    {
        $database = (string) config('database.connections.sqlite.database');
        $folder = dirname($database);

        if (! is_dir($folder) || ! is_writable($folder)) {
            return $this->fails(__('The folder :folder is missing, or the program cannot write it. It has to belong to the user :user.', [
                'folder' => $folder, 'user' => (posix_getpwuid(posix_geteuid())['name'] ?? '?').' ('.posix_geteuid().')',
            ]));
        }

        try {
            SettingsFile::make(Places::settings(base_path()));
        } catch (Throwable $exception) {
            return $this->fails(__('The settings file could not be written.'), $exception);
        }

        if (! file_exists($database)) {
            $mask = umask(0077);
            touch($database);
            umask($mask);
        }

        if (! $this->prepare($state, $backup, "{$folder}/version")) {
            return self::FAILURE;
        }

        try {
            $updater->migrate();
        } catch (Throwable $exception) {
            return $this->fails(__('The database could not be updated. It is the same as before.').' '.$this->consequence($state), $exception);
        }

        @file_put_contents("{$folder}/version", Version::current());

        try {
            $publisher->publish();
        } catch (Throwable $exception) {
            return $this->fails(__('The start page could not be updated, visitors still see the previous one.').' '.Publisher::reason($exception), $exception);
        }

        $this->info(__('erbstart :version is ready.', ['version' => Version::current()]));

        return self::SUCCESS;
    }

    /**
     * What comes before touching an existing database.
     */
    private function prepare(DatabaseState $state, Backup $backup, string $versionFile): bool
    {
        try {
            if ($state->unknown() !== []) {
                $this->fails(__('The database was made by a newer version of the program, so nothing was changed. Install that version again, or put back a backup from before it: :command', ['command' => 'php artisan erbstart:restore']).' '.$this->consequence($state));

                return false;
            }

            $backup->makeFolder();

            // Without a single table there is nothing to save: a new installation, or one that was interrupted.
            if (DB::scalar('SELECT count(*) FROM sqlite_master') > 0 && ($state->pending() !== [] || trim((string) @file_get_contents($versionFile)) !== Version::current())) {
                $this->info(__('Backup: :file', ['file' => $backup->make()]));
            }
        } catch (Throwable $exception) {
            $this->fails(__('The backup could not be made, so nothing was changed.').' '.$this->consequence($state), $exception);

            return false;
        }

        return true;
    }

    private function consequence(DatabaseState $state): string
    {
        return $state->fits() ? '' : __('The start page goes on working. The editor is closed until this command succeeds.');
    }

    private function fails(string $message, ?Throwable $exception = null): int
    {
        if ($exception !== null) {
            report($exception);
        }

        $this->error($message);

        if ($exception !== null) {
            $this->line(__('Reason: :reason', ['reason' => $exception->getMessage()]));
        }

        return self::FAILURE;
    }
}
