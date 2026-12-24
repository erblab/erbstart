<?php

namespace App\Console\Commands;

use App\Console\ProgramCommand;
use App\StartPage\Publisher;
use Throwable;

/**
 * Saving publishes by itself; this is for after an update of the program, or after restoring a database.
 */
class PublishPages extends ProgramCommand
{
    protected $signature = 'erbstart:publish';

    public function __construct()
    {
        $this->description = __('Make the start pages again from the data');

        parent::__construct();
    }

    public function handle(Publisher $publisher): int
    {
        try {
            $publisher->publish();
        } catch (Throwable $exception) {
            report($exception);
            $this->error(__('The start page could not be updated, visitors still see the previous one.').' '.Publisher::reason($exception));

            return self::FAILURE;
        }

        $this->info(__('Done.'));

        return self::SUCCESS;
    }
}
