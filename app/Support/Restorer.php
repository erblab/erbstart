<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use SQLite3;
use Throwable;

/**
 * Puts a full backup into the place of the database, while the program may go on running.
 */
class Restorer
{
    public function __construct(private readonly Backup $backup, private readonly DatabaseState $state, private readonly Updater $updater) {}

    /**
     * What is wrong with the file, or null. Nothing is written.
     */
    public function problem(string $file): ?string
    {
        try {
            $copy = self::open($file);

            if ($copy->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                return __('This file is damaged.');
            }

            foreach (['units', 'links', 'users', 'settings', 'audit_logs'] as $table) {
                $copy->query("SELECT count(*) FROM {$table}")->fetchColumn();
            }

            $steps = $copy->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable) {
            return __('This is not a full backup of this program.');
        }

        return $this->state->unknownAmong($steps) === [] ? null : __('This backup was made by a newer version of the program. Install that version first.');
    }

    /**
     * @return string the file that holds the state before it: a backup, or the damaged database itself; empty if there was none
     */
    public function restore(string $file): string
    {
        $database = (string) config('database.connections.sqlite.database');
        $exists = is_file($database) && filesize($database) > 0;
        $isSound = $exists && self::isSound($database);
        // A sound database is copied. If that does not succeed, nothing is touched.
        $previous = $isSound ? $this->backup->make() : ($exists ? self::putAside($database) : '');

        try {
            self::copy($file, $database);
            DB::purge();
            $this->updater->migrate();
        } catch (Throwable $exception) {
            DB::purge();
            $isSound ? self::copy($previous, $database) : self::move($previous, $database);

            throw $exception;
        }

        // Whoever was logged in when the backup was made may not be allowed in any more.
        DB::table('sessions')->delete();

        return $previous;
    }

    private static function copy(string $file, string $database): void
    {
        $mask = umask(0077);

        try {
            $from = new SQLite3($file, SQLITE3_OPEN_READONLY);
            $to = new SQLite3($database);
            $to->busyTimeout(10000);

            if (! $from->backup($to)) {
                throw new RuntimeException('restore/copy: '.$to->lastErrorMsg());
            }

            $to->close();
            $from->close();
        } finally {
            umask($mask);
        }
    }

    private static function isSound(string $database): bool
    {
        try {
            return self::open($database)->query('PRAGMA quick_check')->fetchColumn() === 'ok';
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * A damaged database cannot be copied, but someone may still save something out of it.
     */
    private static function putAside(string $database): string
    {
        $aside = "{$database}.damaged-".now()->format('Ymd-His');
        DB::purge();
        self::move($database, $aside);

        return $aside;
    }

    /**
     * A database is up to three files.
     */
    private static function move(string $from, string $to): void
    {
        foreach (['', '-wal', '-shm'] as $end) {
            @unlink($to.$end);

            if (is_file($from.$end) && ! @rename($from.$end, $to.$end)) {
                throw new RuntimeException("restore/move: {$from}{$end}");
            }
        }
    }

    private static function open(string $file): PDO
    {
        return new PDO("sqlite:{$file}", options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
    }
}
