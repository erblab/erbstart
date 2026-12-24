<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Unit;
use App\Rules\Picture;
use App\Support\Version;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Make;
use Tests\Support\Pictures;
use Tests\TestCase;

/**
 * What is around every screen of the editor: the word mark, the line with the version, the way to the start page.
 */
class EditorFrameTest extends TestCase
{
    use RefreshDatabase;

    public function test_word_mark_and_the_line_with_the_version_are_on_every_screen(): void
    {
        // The logo of the start page belongs to the start page; the editor is always erbstart.
        Setting::current()->update(['logo' => Picture::address(Pictures::png())]);
        $this->actingAs(Make::admin());
        $page = $this->screen('/admin/links');

        $this->assertNotNull($page->querySelector('.fi-topbar .fi-logo svg[aria-label="erbstart"]'));
        $this->assertSame('erbstart '.Version::current().' © 2026–2027', $this->words($page->querySelector('.fi-sidebar .copyright')));
        $this->assertCreditIsWhole($page->querySelector('.fi-sidebar .copyright'));
    }

    public function test_login_has_them_too_but_does_not_tell_the_version(): void
    {
        $page = $this->screen('/admin/login');

        $this->assertNotNull($page->querySelector('.fi-logo svg[aria-label="erbstart"]'));
        $this->assertSame('erbstart © 2026–2027', $this->words($page->querySelector('.copyright')));
        $this->assertCreditIsWhole($page->querySelector('.copyright'));
    }

    public function test_start_page_opens_with_one_click_and_the_arrow_lists_the_units(): void
    {
        [$red] = [Make::unit('red', '192.0.2.0/24'), Make::unit('blue', '198.51.100.0/24')];
        $this->actingAs(Make::admin());

        // From an unknown network that is the page for choosing, so it can be opened from here too.
        $this->assertSame(['/', '/red', '/blue', '/?choose'], $this->ways());

        // On a known one nobody can choose.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.7']);
        $this->assertSame(['/', '/red', '/blue'], $this->ways());

        // An editor gets the own units only.
        $this->actingAs(Make::editor($red));
        $this->assertSame(['/', '/red'], $this->ways());
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->assertSame(['/', '/red', '/?choose'], $this->ways());
    }

    public function test_the_arrow_lists_only_what_opens_from_here(): void
    {
        Make::unit('red', '192.0.2.0/24');
        Make::unit('blue', '198.51.100.0/24');
        $this->actingAs(Make::admin());

        Setting::current()->update(['chooser_enabled' => false]);
        $this->assertSame(['/', '/red', '/blue'], $this->ways());

        Setting::current()->update(['own_network_only' => true]);
        $this->assertSame(['/'], $this->ways());
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.7']);
        $this->assertSame(['/', '/red'], $this->ways());
    }

    public function test_with_a_single_unit_there_is_only_the_button(): void
    {
        $this->actingAs(Make::admin());
        $this->assertSame([], $this->ways(), 'There is no start page yet.');

        Make::unit('red');
        $this->assertSame(['/'], $this->ways());

        Make::unit('blue');
        Unit::firstWhere('slug', 'red')->delete();
        $this->assertSame(['/'], $this->ways());
    }

    public function test_from_the_login_a_link_leads_back_to_the_start_page(): void
    {
        $this->assertNull($this->screen('/admin/login')->querySelector('.back-to-start'), 'There is no start page yet.');

        Make::unit('red');
        $link = $this->screen('/admin/login')->querySelector('.back-to-start a');
        $this->assertSame('Back to the start page', $this->words($link));
        $this->assertSame('/', $link?->getAttribute('href'));
        // Nothing is left open behind it, so it does not need a new tab.
        $this->assertFalse($link->hasAttribute('target'));
    }

    /**
     * Where the button at the top and its list lead.
     *
     * @return list<string>
     */
    private function ways(): array
    {
        return array_map(function (Element $link): string {
            $this->assertSame(['_blank', 'noopener'], [$link->getAttribute('target'), $link->getAttribute('rel')]);

            return $link->getAttribute('href');
        }, [...$this->screen('/admin/links')->querySelectorAll('.start-button a')]);
    }

    private function assertCreditIsWhole(Element $line): void
    {
        $this->assertSame(['https://start.erb.hu', 'https://erb.hu'], array_map(fn ($link): string => $link->getAttribute('href'), [...$line->querySelectorAll('a[target="_blank"][rel="noopener"]')]));
        $this->assertSame(['on-light', 'on-dark'], array_map(fn ($logo): string => $logo->getAttribute('class'), [...$line->querySelectorAll('img[alt="erb"]')]));
    }

    private function screen(string $address): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->get($address)->assertOk()->getContent(), LIBXML_NOERROR);
    }

    private function words(?Element $element): string
    {
        return trim((string) preg_replace('/[\s\x{a0}]+/u', ' ', $element->textContent ?? ''));
    }
}
