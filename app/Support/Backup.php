<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

/**
 * A full copy of the database, made by SQLite itself while the program goes on. Everything is in it: the links, the look
 * with the logo, the users and the log. It holds the password hashes too, so only the program itself can read the file.
 */
class Backup
{
    /**
     * @param  string  $folder  where the files go if no place is given
     */
    public function __construct(private readonly string $folder) {}

    /**
     * @return string the path of the finished file
     */
    public function make(?string $file = null): string
    {
        // Whatever is made here is nobody else's to read, not even for a moment.
        $mask = umask(0077);

        try {
            $file ??= $this->newName();

            if (file_exists($file)) {
                throw new RuntimeException("backup/exists: {$file}");
            }

            try {
                DB::statement('VACUUM INTO ?', [$file]);
                self::verify($file);
            } catch (Throwable $exception) {
                @unlink($file);

                throw $exception;
            }

            return $file;
        } finally {
            umask($mask);
        }
    }

    public function folder(): string
    {
        return $this->folder;
    }

    /**
     * There from the start, so that a backup of another computer can be put into it.
     */
    public function makeFolder(): void
    {
        $mask = umask(0077);

        try {
            if (! is_dir($this->folder) && ! @mkdir($this->folder, recursive: true) && ! is_dir($this->folder)) {
                throw new RuntimeException("backup/folder: {$this->folder}");
            }
        } finally {
            umask($mask);
        }
    }

    /**
     * @return list<string> the names of the backups, the newest first
     */
    public function list(): array
    {
        $files = glob("{$this->folder}/*.sqlite") ?: [];
        usort($files, fn (string $one, string $other): int => [filemtime($other), $other] <=> [filemtime($one), $one]);

        return array_map(basename(...), $files);
    }

    private function newName(): string
    {
        $this->makeFolder();
        $name = "{$this->folder}/erbstart-".now(config('app.display_timezone'))->format('Ymd-His');

        for ($file = "{$name}.sqlite", $more = 2; file_exists($file); $more++) {
            $file = "{$name}-{$more}.sqlite";
        }

        return $file;
    }

    /**
     * Reads the copy back: it has to be sound, and has to hold as many rows as the original.
     */
    private static function verify(string $file): void
    {
        $copy = new PDO("sqlite:{$file}", options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        if ($copy->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException("backup/damaged: {$file}");
        }

        foreach (['units', 'links', 'users', 'settings'] as $table) {
            if ((int) $copy->query("SELECT count(*) FROM {$table}")->fetchColumn() !== DB::table($table)->count()) {
                throw new RuntimeException("backup/differs: {$file}, {$table}");
            }
        }
    }
}
