<?php

namespace App\StartPage;

use RuntimeException;

/**
 * The folder of the ready-made pages. Works without the framework.
 *
 * Every publishing gets a new folder of its own under "releases", and the small file "current" names the one in use.
 * Renaming that file is the only step that visitors can notice, and it either happens or it does not.
 */
class PageStore
{
    /** So long a replaced release stays, because a visitor may just be reading it. */
    private const KEEP_SECONDS = 60;

    public function __construct(private readonly string $folder) {}

    /**
     * The map of the release in use: the units, their networks and when the pages change next.
     *
     * @return ?array<string, mixed>
     */
    public function current(): ?array
    {
        $release = @file_get_contents("{$this->folder}/current");

        $map = $release ? json_decode((string) @file_get_contents("{$this->folder}/releases/{$release}/map.json"), true) : null;

        return is_array($map) && is_array($map['units'] ?? null) && is_array($map['networks'] ?? null) ? ['release' => $release] + $map : null;
    }

    public function page(string $release, string $name): ?string
    {
        return @file_get_contents("{$this->folder}/releases/{$release}/{$name}.html") ?: null;
    }

    /**
     * Writes everything into a new folder, reads it back, and only then puts it into use. If anything goes wrong, the
     * release in use has not been touched.
     *
     * @param  array<string, string>  $pages  HTML by name
     * @param  array<string, mixed>  $map
     */
    public function publish(array $pages, array $map): void
    {
        $release = gmdate('Ymd-His-').bin2hex(random_bytes(4));
        $target = "{$this->folder}/releases/{$release}";
        $files = ['map.json' => json_encode($map, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];

        foreach ($pages as $name => $html) {
            $files["{$name}.html"] = $html;
        }

        // Before writing, not after it: if the disk is full, this may be what makes room.
        $this->removeOldReleases();

        try {
            self::makeFolder($target);

            foreach ($files as $name => $content) {
                $this->write("{$target}/{$name}", $content);
            }

            foreach ($files as $name => $content) {
                if (@file_get_contents("{$target}/{$name}") !== $content) {
                    throw new RuntimeException("pages/differs: {$target}/{$name}");
                }
            }

            $this->write("{$this->folder}/current.new", $release);

            if (! @rename("{$this->folder}/current.new", "{$this->folder}/current")) {
                throw new RuntimeException("pages/rename: {$this->folder}/current");
            }
        } catch (\Throwable $exception) {
            self::removeFolder($target);
            @unlink("{$this->folder}/current.new");

            throw $exception;
        }
    }

    /**
     * Two publishings at once could put the older content in place last, so only one can run.
     *
     * @return ?resource null when someone else is publishing and we did not want to wait
     */
    public function lock(bool $wait)
    {
        self::makeFolder($this->folder);
        $lock = @fopen("{$this->folder}/lock", 'c') ?: throw new RuntimeException("pages/lock: {$this->folder}");

        return flock($lock, $wait ? LOCK_EX : LOCK_EX | LOCK_NB) ? $lock : null;
    }

    /**
     * The mark "pending" is there from the start of a publishing until it succeeds. If it stays, the pages are behind the
     * data, and a later visitor's request tries again.
     */
    public function markPending(): void
    {
        @touch("{$this->folder}/pending");
    }

    public function clearPending(): void
    {
        @unlink("{$this->folder}/pending");
    }

    /**
     * When the publishing that has not succeeded yet was started.
     */
    public function pendingSince(): ?int
    {
        clearstatcache(true, "{$this->folder}/pending");

        return @filemtime("{$this->folder}/pending") ?: null;
    }

    /**
     * Writes a file as far as the disk itself.
     */
    protected function write(string $path, string $content): void
    {
        $file = @fopen($path, 'wb');
        $written = $file && @fwrite($file, $content) === strlen($content) && @fflush($file) && @fsync($file);

        if ($file) {
            fclose($file);
        }

        if (! $written) {
            throw new RuntimeException("pages/write: {$path}");
        }
    }

    private function removeOldReleases(): void
    {
        $current = @file_get_contents("{$this->folder}/current");

        foreach (glob("{$this->folder}/releases/*", GLOB_ONLYDIR) ?: [] as $folder) {
            if (basename($folder) !== $current && (int) @filemtime($folder) < time() - self::KEEP_SECONDS) {
                self::removeFolder($folder);
            }
        }
    }

    private static function makeFolder(string $folder): void
    {
        if (! is_dir($folder) && ! @mkdir($folder, 0775, true) && ! is_dir($folder)) {
            throw new RuntimeException("pages/folder: {$folder}");
        }
    }

    private static function removeFolder(string $folder): void
    {
        array_map(fn (string $file): bool => @unlink($file), glob("{$folder}/*") ?: []);
        @rmdir($folder);
    }
}
