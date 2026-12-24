<?php

namespace App\Console;

use App\Support\Places;
use Illuminate\Console\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Base of the program's own commands. They refuse to run as root: the files made that way would not belong to the web
 * server, so the program could not write them any more.
 */
abstract class ProgramCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $owner = self::rightUser(posix_geteuid(), (int) @fileowner(Places::data()));

        if ($owner !== null) {
            $this->error(__('As root this would spoil the rights of the files. Run it as the user of the web server: :command', ['command' => "runuser -u {$owner} -- php artisan {$this->getName()}"]));

            return self::FAILURE;
        }

        return parent::execute($input, $output);
    }

    /**
     * @return ?string who should run it instead; null: it is all right
     */
    public static function rightUser(int $user, int $owner): ?string
    {
        return $user === 0 && $owner !== 0 ? (posix_getpwuid($owner)['name'] ?? "#{$owner}") : null;
    }
}
