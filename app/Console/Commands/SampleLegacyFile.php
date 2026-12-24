<?php

namespace App\Console\Commands;

use App\Console\ProgramCommand;
use Database\Samples\LegacySample;

/**
 * Writes an invented file for trying out erbstart:import-legacy.
 */
class SampleLegacyFile extends ProgramCommand
{
    protected $signature = 'erbstart:sample-legacy {file} {--faulty}';

    public function __construct()
    {
        $this->description = __('Write an invented file of the predecessor program, for trying out the import');

        parent::__construct();
    }

    public function handle(): int
    {
        $file = $this->argument('file');

        if (file_exists($file)) {
            $this->error(__('This file already exists.'));

            return self::FAILURE;
        }

        file_put_contents($file, json_encode($this->option('faulty') ? LegacySample::faulty() : LegacySample::good(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info(__('Done.'));

        return self::SUCCESS;
    }
}
