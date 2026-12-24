<?php

namespace Tests\Support;

use App\StartPage\PageStore;

/**
 * Behaves like a disk with room for only so many more bytes: the file that does not fit is left cut off.
 */
class FaultyStore extends PageStore
{
    public int $room = PHP_INT_MAX;

    /** Reports success although the end of the file is missing, like a disk that lies. */
    public bool $lies = false;

    protected function write(string $path, string $content): void
    {
        if (strlen($content) > $this->room) {
            file_put_contents($path, substr($content, 0, $this->room));
            $this->room = 0;

            if (! $this->lies) {
                throw new \RuntimeException("No space left on device: {$path}");
            }

            return;
        }

        $this->room -= strlen($content);
        parent::write($path, $content);
    }
}
