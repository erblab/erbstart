<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Rules\Picture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Pictures;
use Tests\TestCase;

/**
 * What counts as a logo is decided by the content of the file.
 */
class LogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_png_jpg_and_webp_are_logos(): void
    {
        foreach (['png' => Pictures::png(), 'jpeg' => Pictures::jpg(), 'webp' => Pictures::webp()] as $type => $content) {
            Setting::current()->update(['logo' => Picture::address($content)]);
            $this->assertStringStartsWith("data:image/{$type};base64,", Setting::current()->logo);
        }

        Setting::current()->update(['logo' => null]);
        $this->assertNull(Setting::current()->logo);
    }

    #[DataProvider('others')]
    public function test_nothing_else_is(string $address): void
    {
        $this->assertRefused(fn () => Setting::current()->update(['logo' => $address]));
        $this->assertNull(Setting::current()->logo);
    }

    public static function others(): array
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $gif = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF!\xF9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";
        $png = Pictures::png();
        $as = fn (string $type, string $content): string => "data:image/{$type};base64,".base64_encode($content);

        return [
            'SVG' => [$as('svg+xml', $svg)],
            'SVG called a PNG' => [$as('png', $svg)],
            'web page called a PNG' => [$as('png', '<script>alert(1)</script>')],
            'GIF' => [$as('gif', $gif)],
            'GIF called a PNG' => [$as('png', $gif)],
            'JPG called a PNG' => [$as('png', Pictures::jpg())],
            'PNG with a script after its end' => [$as('png', $png.'<script>alert(1)</script>')],
            'cut-off PNG' => [$as('png', substr($png, 0, -20))],
            'only the start of a PNG' => [$as('png', substr($png, 0, 33))],
            'damaged PNG' => [$as('png', substr_replace($png, 'x', 45, 1))],
            'cut-off JPG' => [$as('jpeg', substr(Pictures::jpg(), 0, -2))],
            'cut-off WebP' => [$as('webp', substr(Pictures::webp(), 0, -2))],
            'WebP with something after its end' => [$as('webp', Pictures::webp().'x')],
            'too wide' => [$as('png', Pictures::png(Picture::MAX_PIXELS + 1, 1))],
            'too high' => [$as('png', Pictures::png(1, Picture::MAX_PIXELS + 1))],
            'outside address' => ['https://example.com/logo.png'],
            'the way out of the attribute' => [$as('png', $png).'" onerror="alert(1)'],
            'the way out of the type' => ['data:image/png" onerror="alert(1);base64,'.base64_encode($png)],
            'line break in it' => [chunk_split($as('png', $png))],
            'nothing in it' => ['data:image/png;base64,'],
        ];
    }

    public function test_too_big_file_is_refused_with_the_limit(): void
    {
        $noise = Pictures::png(1, 1).random_bytes(Picture::MAX_KILOBYTES * 1024);

        $this->assertStringContainsString((string) Picture::MAX_KILOBYTES, $this->assertRefused(fn () => Setting::current()->update(['logo' => 'data:image/png;base64,'.base64_encode($noise)]))->getMessage());
    }

    public function test_log_tells_which_picture_it_was_without_the_picture_itself(): void
    {
        Setting::current()->update(['logo' => Picture::address(Pictures::png(4, 2))]);
        Setting::current()->update(['logo' => Picture::address(Pictures::png(4, 2, "\0\0\0"))]);

        [$first, $second] = AuditLog::query()->where('subject_type', 'settings')->orderBy('id')->get()->map(fn (AuditLog $log): array => $log->getAttributeValue('changes')['logo'])->all();
        $this->assertNull($first['old']);
        $this->assertMatchesRegularExpression('/^PNG, 4 × 2, [0-9a-f]{8}$/', $first['new']);
        $this->assertSame($first['new'], $second['old']);
        $this->assertNotSame($second['old'], $second['new'], 'The same size, but another picture.');
    }
}
