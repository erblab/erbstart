<?php

namespace Tests\Support;

/**
 * Small invented pictures, each a whole and valid file.
 */
class Pictures
{
    /**
     * One colour all over.
     */
    public static function png(int $width = 4, int $height = 2, string $colour = "\x20\x60\x90"): string
    {
        $block = fn (string $name, string $content): string => pack('N', strlen($content)).$name.$content.hash('crc32b', $name.$content, true);

        return "\x89PNG\r\n\x1A\n"
            .$block('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$block('IDAT', (string) gzcompress(str_repeat("\0".str_repeat($colour, $width), $height)))
            .$block('IEND', '');
    }

    /**
     * 1 × 1 pixel.
     */
    public static function webp(): string
    {
        return (string) base64_decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA');
    }

    /**
     * 1 × 1 pixel.
     */
    public static function jpg(): string
    {
        return (string) base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/yQALCAABAAEBAREA/8wABgAQEAX/2gAIAQEAAD8A0s8g/9k=');
    }
}
