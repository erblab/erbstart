<?php

namespace App\Support;

use Illuminate\Database\Migrations\Migrator;
use Throwable;

/**
 * Whether the database belongs to this version of the program. Between putting a new version into place and updating the
 * database, or after an update that did not succeed, it does not.
 */
class DatabaseState
{
    public function __construct(private readonly Migrator $migrator) {}

    /**
     * @return list<string> the steps that the database still needs
     */
    public function pending(): array
    {
        return array_values(array_diff($this->known(), $this->done()));
    }

    /**
     * @return list<string> steps that this program does not know: a newer version has made them
     */
    public function unknown(): array
    {
        return $this->unknownAmong($this->done());
    }

    /**
     * @param  list<string>  $steps
     * @return list<string>
     */
    public function unknownAmong(array $steps): array
    {
        return array_values(array_diff($steps, $this->known()));
    }

    /**
     * Also "no" if the database cannot be read at all.
     */
    public function fits(): bool
    {
        try {
            return $this->pending() === [] && $this->unknown() === [];
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<string>
     */
    private function known(): array
    {
        return array_keys($this->migrator->getMigrationFiles([...$this->migrator->paths(), database_path('migrations')]));
    }

    /**
     * @return list<string>
     */
    private function done(): array
    {
        return $this->migrator->repositoryExists() ? $this->migrator->getRepository()->getRan() : [];
    }
}
