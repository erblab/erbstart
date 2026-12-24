<?php

namespace App\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Brings the database to this version of the program, all the steps or none of them: whatever goes wrong, even a power
 * cut, the database stays as it was.
 */
class Updater
{
    public function __construct(private readonly Kernel $console, private readonly DatabaseState $state) {}

    /**
     * SQLite can take back changes of the structure too, so a single transaction holds every step.
     */
    public function migrate(): void
    {
        $connection = DB::connection();
        // Some steps make a table again. With the references watched, dropping the old one would delete the rows of other
        // tables, and inside a transaction this cannot be switched any more. They are checked at the end instead.
        $connection->statement('PRAGMA foreign_keys = 0');

        try {
            $connection->beginTransaction();

            try {
                if ($this->console->call('migrate', ['--force' => true]) !== 0) {
                    throw new RuntimeException('update/migrate');
                }

                $this->check();
                $connection->commit();
            } catch (Throwable $exception) {
                try {
                    $connection->rollBack();
                } catch (Throwable) {
                    // On a full disk SQLite has already taken it back by itself.
                }

                throw $exception;
            }
        } finally {
            $connection->statement('PRAGMA foreign_keys = 1');
        }
    }

    private function check(): void
    {
        if (DB::scalar('PRAGMA integrity_check') !== 'ok') {
            throw new RuntimeException('update/damaged');
        }

        if (DB::select('PRAGMA foreign_key_check') !== []) {
            throw new RuntimeException('update/references');
        }

        if (! $this->state->fits()) {
            throw new RuntimeException('update/incomplete');
        }
    }
}
