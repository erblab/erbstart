<?php

namespace Tests\Feature;

use App\Models\FooterLink;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Setting;
use App\Models\Unit;
use App\Rules\Picture;
use App\StartPage\PageStore;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Make;
use Tests\Support\Pictures;
use Tests\TestCase;

/**
 * The page of a unit as a single file that opens without the internet.
 */
class DownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_file_has_everything_inside_and_calls_nothing(): void
    {
        $unit = Make::unit('one');
        Make::unit('two');
        Setting::current()->update(['logo' => Picture::address(Pictures::png())]);
        Make::contents();
        Make::content(QuickLink::class, [], ['label' => 'Printer', 'url' => 'https://printer.example.com', 'icon' => 'printer-fill']);

        foreach (['barlow' => 8, 'inter' => 6, 'source-serif-4' => 6] as $font => $faces) {
            Setting::current()->update(['font' => $font]);
            $html = (string) $this->html('one_download');
            $page = HTMLDocument::createFromString($html, LIBXML_NOERROR);

            $this->assertSame(0, $page->querySelectorAll('link[rel=stylesheet], script[src], iframe, object, source, base')->length);
            foreach ([...$page->querySelectorAll('[src], link[href]')] as $element) {
                $this->assertStringStartsWith('data:', $element->getAttribute('src') ?? $element->getAttribute('href'));
            }

            $css = implode('', array_map(fn ($style): string => $style->textContent, iterator_to_array($page->querySelectorAll('style'))));
            $this->assertStringNotContainsString('@import', $css);
            preg_match_all('/url\((.{0,30})/', $css, $loaded);
            $this->assertCount($faces + 1, $loaded[1], 'The chosen typeface and the icons.');
            foreach ($loaded[1] as $address) {
                $this->assertStringStartsWith('"data:font/woff2;base64,', $address);
            }

            // Every icon on the page has its picture, and nothing leads back to the program.
            preg_match_all('/class="bi bi-([a-z0-9-]+)"/', $html, $icons);
            $this->assertContains('printer-fill', $icons[1]);
            foreach ($icons[1] as $icon) {
                $this->assertStringContainsString(".bi-{$icon}::before", $css);
            }
            $this->assertStringNotContainsString('.bi-airplane::before', $css);
            $this->assertStringNotContainsString('/* styles */', $css);
            $this->assertSame(0, $page->querySelectorAll('a[href^="/"], a[href^="?"]')->length);
        }

        $this->assertSame($this->texts('one'), $this->texts('one_download'), 'It says the same as the page itself.');
    }

    public function test_only_the_script_of_the_program_can_run_in_it(): void
    {
        $odd = '"\'><script>alert(1)</script><img src=x onerror=alert(1)> /* styles */ </title></style>';
        $address = 'https://example.com/?a="><script>alert(1)</script>';
        Unit::create(['name' => $odd, 'short_name' => '"><script>x</script>', 'slug' => 'odd']);
        Setting::current()->update(['title' => $odd, 'logo_text' => '<script>alert(1)</script>', 'logo_subtext' => '<img src=x onerror=alert(1)>', 'logo' => Picture::address(Pictures::png())]);
        $link = Make::link([], ['category_id' => Make::category($odd)->id, 'name' => $odd, 'label' => $odd, 'note' => $odd, 'url' => $address, 'help_url' => $address, 'help_text' => $odd]);
        Make::badge($link, [], ['label' => $odd, 'hint' => $odd, 'url' => $address]);
        Make::content(QuickLink::class, [], ['label' => $odd, 'url' => $address]);
        Make::content(FooterLink::class, [], ['label' => $odd, 'url' => $address]);
        Make::content(Message::class, [], ['title' => $odd, 'body' => $odd]);

        $page = HTMLDocument::createFromString((string) $this->html('odd_download'), LIBXML_NOERROR);
        $script = file_get_contents(public_path('js/start.js'));
        $this->assertSame([1, $script], [$page->querySelectorAll('script')->length, $page->querySelector('script')->textContent]);
        $this->assertSame([2, 1], [$page->querySelectorAll('style')->length, $page->querySelectorAll('img:not(.copyright img)')->length]);
        $this->assertSame(0, $page->querySelectorAll('[onerror], [onclick], [onload]')->length);

        // Even if something got through, the browser itself would refuse to run or load it.
        $policy = $page->querySelector('meta[http-equiv="Content-Security-Policy"]')->getAttribute('content');
        $this->assertStringContainsString("default-src 'none'; script-src 'sha256-".base64_encode(hash('sha256', $script, true))."';", $policy);
        $this->assertDoesNotMatchRegularExpression("~https?:|script-src[^;]*unsafe|\*|'self'~", $policy);

        foreach (['h1', '.unit', '.card h2', '.note', '[data-badge]', '[data-quick]', '[data-footer]', '[data-message] strong'] as $place) {
            $this->assertStringContainsString('<script>alert(1)</script>', $page->querySelector($place)->textContent, $place);
        }
    }

    public function test_where_it_is_switched_off_there_is_neither_a_file_nor_a_button(): void
    {
        $one = Make::unit('one');
        Make::unit('two');
        $button = fn (string $name): bool => str_contains((string) $this->html($name), '?download"');
        $this->assertSame([true, true, true, false], [$button('one'), $button('one_choice'), $button('two'), $button('_choose')]);
        $this->assertNotNull($this->html('one_download'));

        $one->update(['download_enabled' => false]);
        $this->assertSame([false, false, true], [$button('one'), $button('one_choice'), $button('two')]);
        $this->assertNull($this->html('one_download'));
        $this->assertNotNull($this->html('two_download'));
    }

    /**
     * Nobody refreshes the file, so it has to know itself until when a message is of use.
     */
    public function test_message_carries_its_last_day_only_in_the_file(): void
    {
        Make::unit('one');
        Make::content(Message::class, [], ['title' => 'Until', 'ends_on' => '2099-05-06']);
        Make::content(Message::class, [], ['title' => 'Always']);

        $this->assertSame(1, substr_count((string) $this->html('one_download'), 'data-until="2099-05-06"'));
        $this->assertSame(1, substr_count((string) $this->html('one_download'), ' data-until="'));
        $this->assertStringNotContainsString('data-until', (string) $this->html('one'));
    }

    private function html(string $name): ?string
    {
        $store = app(PageStore::class);

        return $store->page($store->current()['release'], $name);
    }

    private function texts(string $name): string
    {
        $page = HTMLDocument::createFromString((string) $this->html($name), LIBXML_NOERROR);

        return (string) preg_replace('/\s+/', ' ', $page->querySelector('header')->textContent.$page->querySelector('main')->textContent.$page->querySelector('nav')->textContent);
    }
}
