<?php

namespace Tests\Feature;

use App\Enums\ColorScheme;
use App\Enums\Preset;
use App\StartPage\Theme;
use App\Support\Colour;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The colours reckoned from the four that can be set.
 */
class ThemeTest extends TestCase
{
    /** What is written on what. */
    private const TEXTS = [
        ['--ink', '--card'], ['--muted', '--card'], ['--link', '--card'], ['--ink', '--tint'], ['--muted', '--tint'], ['--link', '--tint'], ['--ink', '--info'], ['--link', '--info'],
        ['--page-ink', '--page'], ['--main-ink', '--main'], ['--accent-ink', '--accent'], ['--ink', '--warning'], ['--ink', '--critical'],
        ['--head-ink', '--head'], ['--head-ink', '--head-end'], ['--head-ink', '--head-box'], ['--head-hint', '--head-box'],
    ];

    public function test_empty_settings_give_the_look_of_the_program(): void
    {
        $light = array_map(strval(...), (new Theme)->light());
        $dark = array_map(strval(...), (new Theme)->dark());

        $this->assertSame(['#0e7490', '#0e7490', '#0e7490', '#2b2d31', '#2b2d31', '#0e7490', '#f4f5f6'], [$light['--main'], $light['--link'], $light['--accent'], $light['--head'], $light['--head-end'], $light['--block'], $light['--page']]);
        $this->assertSame(['#4db8d4', '#2b2d31', '#34373c', '#0e7490'], [$dark['--link'], $dark['--page'], $dark['--card'], $dark['--block']]);
        $this->assertSame([], (new Theme)->notes());
        $this->assertEquals(new Theme, new Theme('#0e7490', '#2b2d31', '#0e7490', '#f4f5f6'));
    }

    public function test_each_colour_changes_its_own_part(): void
    {
        $theme = array_map(strval(...), (new Theme('#7a1f5c', '#114422', '#c08a00', '#e8f0e0'))->light());

        $this->assertSame(['#7a1f5c', '#7a1f5c', '#114422', '#c08a00', '#e8f0e0'], [$theme['--main'], $theme['--link'], $theme['--head'], $theme['--accent'], $theme['--page']]);
        $this->assertSame(['#ffffff', 'transparent'], [$theme['--block'], $theme['--block-letter']], 'The word mark is in one colour on a header of another colour.');
        $this->assertSame('#7a1f5c', (string) (new Theme('#7a1f5c'))->light()['--accent'], 'Without a highlight colour it is the main one.');
    }

    #[DataProvider('colours')]
    public function test_every_text_can_be_read_whatever_the_colours_are(string $main, string $header, string $accent, string $page, bool $hasGradient): void
    {
        $theme = new Theme($main, $header, $accent, $page, $hasGradient);

        foreach (['light' => $theme->light(), 'dark' => $theme->dark()] as $mode => $colours) {
            foreach (self::TEXTS as [$text, $background]) {
                $contrast = Colour::of($colours[$text])->contrast(Colour::of($colours[$background]));
                $this->assertGreaterThanOrEqual(4.5, $contrast, "{$mode}: {$text} {$colours[$text]} on {$background} {$colours[$background]}");
            }

            $this->assertGreaterThanOrEqual($mode === 'dark' ? 3 : 1, Colour::of($colours['--accent'])->contrast(Colour::of($colours['--card'])));
        }

        $this->assertLessThan(2, Colour::of($theme->dark()['--page'])->contrast(Colour::of('#000000')), 'Dark is dark.');
    }

    public static function colours(): iterable
    {
        foreach (Preset::cases() as $preset) {
            yield $preset->name => array_map(fn (mixed $value): mixed => $value ?? '', array_values($preset->colours()));
        }

        $some = ['#0e7490', '#000000', '#ffffff', '#ffff00', '#003399', '#c8a951', '#777777', '#ff0000', '#00ff88', '#767676', '#2b2d31'];

        foreach ($some as $index => $main) {
            foreach ($some as $header) {
                yield "{$main} {$header}" => [$main, $header, $some[($index + 3) % count($some)], $some[($index + 7) % count($some)], $index % 2 === 0];
            }
        }
    }

    /**
     * The logo at the bottom goes with what can be seen, however that came about.
     */
    public function test_each_mode_shows_the_logo_made_for_it(): void
    {
        $shown = fn (string $css): array => [substr_count($css, '--on-light:inline;--on-dark:none'), substr_count($css, '--on-light:none;--on-dark:inline')];
        $theme = new Theme;

        $this->assertSame([1, 0], $shown($theme->css(ColorScheme::Light)));
        $this->assertSame([1, 1], $shown($theme->css(ColorScheme::Dark)), 'On paper it is light.');
        $this->assertStringContainsString('--on-light:none', explode('@media screen', $theme->css(ColorScheme::Dark))[1]);
        $this->assertSame([1, 2], $shown($theme->css(ColorScheme::System)), 'Wherever the colours change, the logo does too.');

        $sheet = (string) file_get_contents(public_path('css/start.css'));
        $this->assertStringContainsString('.on-light { display: var(--on-light); }', $sheet);
        $this->assertStringContainsString('.on-dark { display: var(--on-dark); }', $sheet);
    }

    public function test_ready_made_colours_differ_and_need_no_correction(): void
    {
        $seen = [];

        foreach (Preset::cases() as $preset) {
            $colours = $preset->colours();
            $theme = new Theme(...array_values($colours));
            $this->assertSame([], $theme->notes(), $preset->name);
            $this->assertSame($colours['primary_color'] ?? Theme::MAIN, (string) $theme->light()['--link'], $preset->name);
            $this->assertSame($preset, Preset::of($colours));
            $seen[] = implode(array_map(strval(...), $colours));

            foreach (array_filter($colours, is_string(...)) as $colour) {
                $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $colour);
            }
        }

        $this->assertCount(10, array_unique($seen));
        $this->assertNull(Preset::of(['primary_color' => '#123456']));
    }

    public function test_gradient_ends_in_another_shade_of_the_header(): void
    {
        $this->assertSame('#114422', (string) (new Theme(header: '#114422'))->light()['--head-end']);
        $this->assertNotSame('#114422', (string) (new Theme(header: '#114422', hasGradient: true))->light()['--head-end']);
    }

    public function test_hardly_readable_colours_are_told(): void
    {
        $this->assertCount(1, (new Theme('#f2c200'))->notes());
        $this->assertStringContainsString((string) (new Theme('#f2c200'))->light()['--link'], (new Theme('#f2c200'))->notes()[0]);
        $this->assertCount(1, (new Theme(accent: '#fff8e0'))->notes());
        $this->assertCount(2, (new Theme('#ffffff'))->notes());
        $this->assertSame([], (new Theme('#003399', '#ffffff', '#c8a951', '#000000'))->notes());
    }

    public function test_dark_comes_from_the_computer_the_visitor_or_the_admin(): void
    {
        [$light, $dark] = ['--page:#f4f5f6', '--page:#2b2d31'];
        $css = array_map((new Theme)->css(...), ['system' => ColorScheme::System, 'light' => ColorScheme::Light, 'dark' => ColorScheme::Dark]);

        $this->assertSame([1, 2], [substr_count($css['system'], $light), substr_count($css['system'], $dark)]);
        $this->assertStringContainsString('(prefers-color-scheme:dark){:root:not([data-mode=light])', $css['system']);
        $this->assertStringContainsString(':root[data-mode=dark]', $css['system']);
        $this->assertSame([1, 0], [substr_count($css['light'], $light), substr_count($css['light'], $dark)]);
        $this->assertSame([1, 1], [substr_count($css['dark'], $light), substr_count($css['dark'], $dark)], 'On paper it is light even then.');
        $this->assertStringContainsString('@media screen{:root{color-scheme:dark', $css['dark']);
        $this->assertStringNotContainsString('data-mode', $css['light'].$css['dark'], 'The choice of the visitor counts for nothing.');
    }

    public function test_logo_made_for_a_light_header_keeps_it_in_dark(): void
    {
        $this->assertSame(['transparent', '#fafafa'], [(new Theme(header: '#fafafa'))->light()['--plate'], (new Theme(header: '#fafafa'))->dark()['--plate']]);
        $this->assertSame('transparent', (new Theme(header: '#114422'))->dark()['--plate']);
    }
}
