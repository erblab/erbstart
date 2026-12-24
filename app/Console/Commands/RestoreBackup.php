<?php

namespace App\Console\Commands;

use App\Console\ProgramCommand;
use App\Models\AuditLog;
use App\StartPage\Publisher;
use App\Support\Backup;
use App\Support\Restorer;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;

/**
 * Puts back what erbstart:backup, an update or a loading has saved. The present state is saved before it.
 */
class RestoreBackup extends ProgramCommand
{
    protected $signature = 'erbstart:restore {file?} {--force}';

    public function __construct()
    {
        $this->description = __('Put back a full backup. Without a name it lists the ones there are');

        parent::__construct();
    }

    public function handle(Backup $backups, Restorer $restorer, Publisher $publisher): int
    {
        $file = $this->argument('file') ?? $this->choose($backups);

        if ($file === null) {
            return self::FAILURE;
        }

        // The name alone means one of the backups the program has made.
        $file = str_contains($file, '/') ? $file : $backups->folder()."/{$file}";
        $problem = is_file($file) ? $restorer->problem($file) : __('There is no such file: :file', ['file' => $file]);

        if ($problem !== null) {
            $this->error($problem);

            return self::FAILURE;
        }

        if (! $this->option('force')) {
            // Not in the question itself, because that is cut to the width of the window.
            $this->line(__('Everything, the users too, becomes what it was in :file. The present state is saved before.', ['file' => basename($file)]));
        }

        if (! $this->option('force') && ! ($this->input->isInteractive() && confirm(__('Do you want to go on?'), default: false, yes: __('Yes'), no: __('No')))) {
            $this->warn(__('Nothing was changed.'));

            return self::FAILURE;
        }

        try {
            $previous = $restorer->restore($file);
        } catch (Throwable $exception) {
            report($exception);
            $this->error(__('The backup could not be put back.'));
            $this->line(__('Reason: :reason', ['reason' => $exception->getMessage()]));

            return self::FAILURE;
        }

        if ($previous !== '') {
            $this->info(__('The state before it: :file', ['file' => $previous]));
        }

        AuditLog::record('restored_backup', null);

        try {
            $publisher->publish();
        } catch (Throwable $exception) {
            report($exception);
            $this->error(__('The start page could not be updated, visitors still see the previous one.').' '.Publisher::reason($exception));

            return self::FAILURE;
        }

        $this->info(__('The backup is in use. Everybody has to log in again.'));

        return self::SUCCESS;
    }

    private function choose(Backup $backups): ?string
    {
        $files = $backups->list();

        if ($files === []) {
            $this->error(__('There is no backup in :folder yet.', ['folder' => $backups->folder()]));

            return null;
        }

        if ($this->input->isInteractive()) {
            return (string) select(__('Which one?'), $files, scroll: 10);
        }

        $this->line(implode("\n", $files));

        return null;
    }
}
