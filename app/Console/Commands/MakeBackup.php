<?php

namespace App\Console\Commands;

use App\Console\ProgramCommand;
use App\Support\Backup;
use Throwable;

/**
 * A full copy, with the users and the log too. What can be saved on the screens has only the content and the look.
 */
class MakeBackup extends ProgramCommand
{
    protected $signature = 'erbstart:backup {file?}';

    public function __construct()
    {
        $this->description = __('Make a full backup of the database, by default into the folder "backups" next to it');

        parent::__construct();
    }

    public function handle(Backup $backup): int
    {
        $file = $this->argument('file');

        if ($file !== null && file_exists($file)) {
            $this->error(__('This file already exists.'));

            return self::FAILURE;
        }

        try {
            $file = $backup->make($file);
        } catch (Throwable $exception) {
            report($exception);
            $this->error(__('The backup could not be made.').' '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info(__('The backup is ready: :file (:size KB)', ['file' => $file, 'size' => (int) ceil(filesize($file) / 1024)]));

        return self::SUCCESS;
    }
}
