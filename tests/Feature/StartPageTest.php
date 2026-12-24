<?php

namespace Tests\Feature;

use App\Enums\Font;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Setting;
use App\Models\Unit;
use App\Rules\Picture;
use App\StartPage\PageStore;
use App\StartPage\Publisher;
use App\StartPage\Theme;
use Dom\HTMLDocument;
use Dom\ParentNode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Make;
use Tests\Support\Pictures;
use Tests\TestCase;

/**
 * What is on the ready-made pages.
 */
class StartPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_unit_gets_its_own_content(): void
    {
        [$red, $blue] = [Make::unit('red'), Make::unit('blue')];
        $category = Make::category('Tools');
        $common = Make::link([], ['category_id' => $category->id, 'name' => 'Common', 'url' => 'https://common.example.com', 'note' => 'For all']);
        $common->units()->attach($blue, ['url' => 'https://blue.example.com', 'note' => 'Only for blue']);
        Make::link([$red], ['category_id' => $category->id, 'name' => 'Red only']);
        Make::link([$blue], ['name' => 'Blue only', 'category_id' => Make::category('Blue things')->id]);
        Make::badge($common, [], ['label' => 'Everyone']);
        Make::badge($common, [$red], ['label' => 'Red badge']);
        Make::content(QuickLink::class, [$red], ['label' => 'Red quick', 'url' => 'https://q.example.com', 'icon' => 'sun']);
        Make::content(FooterLink::class, [$blue], ['label' => 'Blue footer', 'url' => 'mailto:x@example.com']);

        $page = $this->page('red');
        $this->assertSame(['Common', 'Red only'], $this->texts($page, '.name'));
        $this->assertSame(['Tools'], $this->texts($page, '.card h2'), 'A category without a link does not appear.');
        $this->assertSame(['Everyone', 'Red badge'], $this->texts($page, '[data-badge]'));
        $this->assertSame(['For all'], $this->texts($page, '.note'));
        $this->assertSame('https://common.example.com', $page->querySelector('a.name')->getAttribute('href'));
        $this->assertSame(['Red quick'], $this->texts($page, '[data-quick]'));
        $this->assertNotNull($page->querySelector('[data-quick] .bi-sun'));
        $this->assertSame([], $this->texts($page, '[data-footer]'));

        $page = $this->page('blue');
        $this->assertSame(['Common', 'Blue only'], $this->texts($page, '.name'));
        $this->assertSame(['Everyone'], $this->texts($page, '[data-badge]'));
        $this->assertSame(['Only for blue'], $this->texts($page, '.note'));
        $this->assertSame('https://blue.example.com', $page->querySelector('a.name')->getAttribute('href'));
        $this->assertSame([], $this->texts($page, '[data-quick]'));
        $this->assertSame(['Blue footer'], $this->texts($page, '[data-footer]'));
        $this->assertSame(["erbstart ©\u{a0}2026–2027"], $this->texts($page, '.copyright'));
        $this->assertSame('Unit blue', trim($page->querySelector('.unit')->textContent));
    }

    public function test_link_shows_its_label_help_note_and_badges(): void
    {
        Make::unit('one');
        $link = Make::link([], ['name' => 'Canteen', 'label' => 'today', 'url' => null, 'note' => "First\nSecond", 'is_highlighted' => true]);
        Make::badge($link, [], ['label' => 'Menu', 'url' => 'https://menu.example.com', 'hint' => 'This week']);
        Make::badge($link, [], ['label' => 'Allergens', 'url' => null]);

        $item = $this->page('one')->querySelector('[data-link]');
        $this->assertSame('highlighted', $item->className);
        $this->assertSame('SPAN', $item->querySelector('.name')->tagName);
        $this->assertSame('Canteen (today)', $item->querySelector('.name')->textContent);
        $this->assertSame("First\nSecond", $item->querySelector('.note')->textContent);
        $this->assertSame('This week', $item->querySelector('a[data-badge]')->getAttribute('title'));
        $this->assertSame('Allergens', $item->querySelector('span[data-badge]')->textContent);

        foreach (['https://help.example.com' => ['Help', 'question-lg', '_blank'], 'mailto:it@example.com' => ['Send an e-mail', 'envelope', null], 'tel:555' => ['Call', 'telephone', null], 'SIP:555' => ['Call', 'telephone', null], 'ftp://files.example.com' => ['Open the folder', 'folder', '_blank']] as $address => [$hint, $icon, $target]) {
            $link->update(['help_url' => $address]);
            $help = $this->page('one')->querySelector('[data-help]');
            $this->assertSame([$address, $hint, $target], [$help->getAttribute('href'), $help->getAttribute('title'), $help->getAttribute('target')]);
            $this->assertNotNull($help->querySelector(".bi-{$icon}"));
        }
    }

    public function test_help_text_opens_at_the_question_mark_with_the_help_link_inside(): void
    {
        Make::unit('one');
        $link = Make::link([], ['help_text' => "Ask at the desk.\n<b>Room 5</b>"]);

        $help = $this->page('one')->querySelector('[data-link] details');
        $this->assertSame("Ask at the desk.\n<b>Room 5</b>", trim($help->querySelector('.bubble')->textContent));
        $this->assertSame(['Help', null], [$help->querySelector('summary')->getAttribute('title'), $help->querySelector('a')]);

        $link->update(['help_url' => 'mailto:it@example.com']);
        $item = $this->page('one')->querySelector('[data-link]');
        $this->assertSame(['mailto:it@example.com', 'Send an e-mail'], [$item->querySelector('.bubble a')->getAttribute('href'), trim($item->querySelector('.bubble a')->textContent)]);
        $this->assertSame(1, $item->querySelectorAll('[data-help]')->length);
    }

    public function test_note_can_have_bold_italic_and_links_and_nothing_else(): void
    {
        $unit = Make::unit('one');
        $link = Make::link();
        $note = fn (string $text): string => tap($link)->update(['note' => $text]) ? trim($this->page('one')->querySelector('.note')->innerHTML) : '';
        $address = 'https://a.example.com/x_(y)?b=1&c=*2*';

        foreach ([
            'Call **before ten**, *please*.' => 'Call <strong>before ten</strong>, <em>please</em>.',
            "**One**\n**Two**" => "<strong>One</strong>\n<strong>Two</strong>",
            "[**Menu** of the week]({$address})" => '<a href="'.e($address).'" target="_blank" rel="noopener"><strong>Menu</strong> of the week</a>',
            '[Write](mailto:a@example.com) or [call](tel:1)' => '<a href="mailto:a@example.com">Write</a> or <a href="tel:1">call</a>',
            '2 * 3 * 4, **, []() [x] (y) \\\\server\\share_a_b' => '2 * 3 * 4, **, []() [x] (y) \\\\server\\share_a_b',
            '<b>x</b> **<script>1</script>** ![x](https://a.example.com)' => '&lt;b&gt;x&lt;/b&gt; <strong>&lt;script&gt;1&lt;/script&gt;</strong> !<a href="https://a.example.com" target="_blank" rel="noopener">x</a>',
            '# Title' => '# Title',
        ] as $text => $html) {
            $this->assertSame($html, $note($text));
        }

        $link->units()->attach($unit, ['note' => 'Ours is **bold**']);
        $this->assertSame('bold', $this->page('one')->querySelector('.note strong')->textContent);
    }

    public function test_bad_address_in_a_note_never_becomes_a_link(): void
    {
        Make::unit('one');
        $link = Make::link();
        DB::table('links')->where('id', $link->id)->update(['note' => 'See [this](javascript:alert(1)) and [that](https://)']);
        Artisan::call('erbstart:publish');

        $this->assertNull($this->page('one')->querySelector('.note a'));
        $this->assertStringContainsString('See this and that', $this->page('one')->querySelector('.note')->textContent);
    }

    public function test_order_and_columns_follow_the_settings(): void
    {
        Make::unit('one');
        $links = [];
        foreach (['A' => 1, 'B' => 2, 'C' => 5, 'D' => 1] as $title => $column) {
            $category = Make::category($title);
            $category->update(['column' => $column]);
            $links[] = Make::link([], ['category_id' => $category->id, 'name' => "Link {$title}"]);
        }

        $columns = fn (): array => array_map(fn ($column): array => $this->texts($column, 'h2'), iterator_to_array($this->page('one')->querySelectorAll('.columns > div')));
        $this->assertSame([['A', 'D'], ['B'], ['C']], $columns());

        Category::reorder(array_map(fn (int $index): int => $links[$index]->category_id, [3, 0, 1, 2]));
        Setting::current()->update(['columns' => 1, 'primary_color' => '#123abc']);
        $this->assertSame([['D', 'A', 'B', 'C']], $columns());
        $style = $this->page('one')->querySelector('style')->textContent;
        $this->assertStringContainsString('--main:#123abc;', $style);
        $this->assertStringEndsWith(':root{--columns:1}', $style);
    }

    public function test_heavier_message_comes_first_and_each_unit_gets_its_own(): void
    {
        [$red, $blue] = [Make::unit('red'), Make::unit('blue')];
        Make::content(Message::class, [], ['title' => 'Information', 'severity' => 'info']);
        Make::content(Message::class, [$red], ['title' => 'Trouble', 'severity' => 'critical', 'body' => 'Since ten']);
        Make::content(Message::class, [], ['title' => 'Careful', 'severity' => 'warning']);
        Make::content(Message::class, [], ['title' => 'Switched off', 'is_active' => false]);

        $this->assertSame(['Trouble', 'Careful', 'Information'], $this->texts($this->page('red'), '[data-message] strong'));
        $this->assertSame(['Careful', 'Information'], $this->texts($this->page('blue'), '[data-message] strong'));
        $this->assertStringContainsString('Since ten', $this->page('red')->querySelector('.message.critical')->textContent);
    }

    public function test_choosing_page_lists_the_units_and_a_single_unit_offers_no_choice(): void
    {
        $this->assertSame([], app(PageStore::class)->current() ?? []);
        $red = Make::unit('red');
        $this->assertNull($this->page('red')->querySelector('a.unit'), 'There is nothing to choose from.');

        Make::unit('blue');
        $this->assertNull($this->page('red')->querySelector('a.unit'), 'On a known network the unit is given.');
        $this->assertSame('/?choose', $this->page('red_choice')->querySelector('a.unit')->getAttribute('href'));
        $this->assertSame($this->texts($this->page('red'), '.unit'), $this->texts($this->page('red_choice'), '.unit'));
        $choices = $this->page('_choose')->querySelectorAll('.chooser a');
        $this->assertSame(['/red?remember', '/blue?remember'], array_map(fn ($link): string => $link->getAttribute('href'), iterator_to_array($choices)));

        $red->delete();
        $this->assertSame(['blue'], app(PageStore::class)->current()['units']);
        $this->assertNull($this->html('red'));
    }

    public function test_choosing_page_has_more_columns_only_for_many_units(): void
    {
        $columns = [];

        foreach (range(1, 12) as $count) {
            Make::unit("u{$count}");
            $columns[$count] = $this->page('_choose')->querySelector('.chooser')->getAttribute('data-columns');
        }

        $this->assertSame([1 => '1', '1', '1', '1', '1', '2', '2', '2', '3', '3', '3', '3'], $columns);
        $css = (string) file_get_contents(public_path('css/start.css'));

        foreach (['2', '3'] as $many) {
            $this->assertStringContainsString(".chooser[data-columns=\"{$many}\"] ul { grid-template-columns: repeat({$many}, minmax(0, 1fr)); }", $css);
        }
    }

    public function test_unit_can_have_an_icon_and_a_description_where_it_is_chosen(): void
    {
        [$red, $blue] = [Make::unit('red'), Make::unit('blue')];
        $list = fn (): string => (string) preg_replace('/\s+/', ' ', $this->page('_choose')->querySelector('.chooser ul')->innerHTML);
        $this->assertSame(' <li><a href="/red?remember">Unit red</a></li> <li><a href="/blue?remember">Unit blue</a></li> ', $list(), 'Without them the buttons are as they were.');

        $red->update(['icon' => 'building', 'description' => 'Papers & letters']);
        $choices = $this->page('_choose')->querySelectorAll('.chooser ul.detailed a');
        $this->assertSame(['Unit red Papers & letters', 'Unit blue'], array_map(fn ($link): string => trim((string) preg_replace('/\s+/', ' ', $link->textContent)), iterator_to_array($choices)));
        $icons = array_map(fn ($link) => $link->querySelector('i'), iterator_to_array($choices));
        $this->assertSame(['bi bi-building', 'bi'], array_map(fn ($icon): string => $icon->className, $icons), 'The place of the icon is there where it is missing, so the names are in line.');
        $this->assertSame(['true', 'true'], array_map(fn ($icon): string => $icon->getAttribute('aria-hidden'), $icons));
        $this->assertSame(1, $this->page('_choose')->querySelectorAll('.chooser small')->length);

        // If none of them has an icon, no place is kept for it.
        $red->update(['icon' => '']);
        $this->assertSame([1, 0], [$this->page('_choose')->querySelectorAll('.chooser ul.detailed')->length, $this->page('_choose')->querySelectorAll('.chooser i')->length]);

        $red->update(['description' => '']);
        $blue->update(['icon' => 'tools']);
        $this->assertSame([0, 2], [$this->page('_choose')->querySelectorAll('.chooser small')->length, $this->page('_choose')->querySelectorAll('.chooser i')->length]);
        $this->assertStringNotContainsString('bi-tools', (string) $this->html('blue'), 'It is only for choosing.');
    }

    public function test_with_choosing_switched_off_there_is_a_message_and_no_page_offers_a_choice(): void
    {
        Make::unit('red');
        Make::unit('blue');
        Setting::current()->update(['chooser_enabled' => false]);

        $this->assertNull($this->html('_choose'));
        $this->assertNull($this->html('red_choice'));
        $this->assertNull($this->page('red')->querySelector('a.unit'));
        $this->assertSame(['There is no start page for this network.', 'Ask whoever runs this page for help.'], $this->texts($this->page('_no-unit'), 'main h2, main p'));
        $this->assertSame('/admin', $this->page('_no-unit')->querySelector('footer a.login')->getAttribute('href'));
        $this->assertStringNotContainsString('Unit red', $this->html('_no-unit'));
        $this->assertStringNotContainsString('?choose', $this->html('_no-unit').$this->html('red'));
        $this->assertFalse(app(PageStore::class)->current()['chooser']);

        Setting::current()->update(['chooser_enabled' => true]);
        $this->assertNull($this->html('_no-unit'));
        $this->assertNotNull($this->page('red_choice')->querySelector('a.unit'));
        $this->assertTrue(app(PageStore::class)->current()['chooser']);
    }

    public function test_with_a_single_unit_or_none_switching_the_choice_off_has_no_effect(): void
    {
        Setting::current()->update(['chooser_enabled' => false]);
        $this->assertStringContainsString('There is nothing here yet.', (string) $this->html('_choose'));

        Make::unit('home');
        $this->assertTrue(app(PageStore::class)->current()['chooser']);
        $this->assertNull($this->html('_no-unit'));

        Make::unit('other');
        $this->assertFalse(app(PageStore::class)->current()['chooser']);
        $this->assertNotNull($this->html('_no-unit'));
    }

    public function test_limit_to_the_own_network_counts_only_with_choosing_switched_off_and_more_units(): void
    {
        $isLimited = fn (): bool => app(PageStore::class)->current()['own_network_only'];
        Make::unit('red');
        $two = Make::unit('blue');
        $this->assertFalse($isLimited());

        Setting::current()->update(['own_network_only' => true]);
        $this->assertFalse($isLimited(), 'Whoever can choose has to get what was chosen.');
        Setting::current()->update(['chooser_enabled' => false]);
        $this->assertTrue($isLimited());

        $two->delete();
        $this->assertFalse($isLimited(), 'A single unit is for everybody.');
    }

    public function test_words_for_an_unknown_network_can_be_given_and_empty_means_the_usual_ones(): void
    {
        Make::unit('red');
        Make::unit('blue');
        $odd = '"><script>alert(1)</script> ő';
        Setting::current()->update(['locale' => 'hu', 'chooser_title' => 'Where do you work?', 'chooser_text' => $odd, 'no_unit_title' => 'Unknown computer', 'no_unit_text' => $odd]);

        $this->assertSame(['Where do you work?', $odd], $this->texts($this->page('_choose'), 'main h2, main p'));
        Setting::current()->update(['chooser_enabled' => false]);
        $this->assertSame(['Unknown computer', $odd], $this->texts($this->page('_no-unit'), 'main h2, main p'));
        $this->assertStringNotContainsString('<script>alert', $this->html('_no-unit'));

        Setting::current()->update(['no_unit_title' => '', 'no_unit_text' => null]);
        $this->assertSame(['Ehhez a hálózathoz nem tartozik kezdőlap.', 'Kérjen segítséget az oldal üzemeltetőjétől.'], $this->texts($this->page('_no-unit'), 'main h2, main p'));
        Setting::current()->update(['chooser_enabled' => true, 'chooser_title' => '', 'chooser_text' => '']);
        $this->assertSame('Válasszon részleget', $this->texts($this->page('_choose'), 'main h2')[0]);
    }

    public function test_every_page_has_a_way_to_the_login(): void
    {
        Make::unit('one');
        Make::unit('two');

        foreach (['one', 'one_choice', '_choose'] as $name) {
            $login = $this->page($name)->querySelector('footer a.login');
            $this->assertSame(['/admin', 'Login', 'Login'], [$login->getAttribute('href'), $login->getAttribute('title'), $login->getAttribute('aria-label')], $name);
        }
    }

    public function test_own_texts_follow_the_language_of_the_settings(): void
    {
        app()->setLocale('en');
        Make::unit('one');
        Make::unit('two');
        Setting::current()->update(['locale' => 'hu', 'title' => 'Árvíztűrő']);

        $this->assertStringContainsString('<html lang="hu">', $this->html('one'));
        $this->assertStringContainsString('Keresés… (Ctrl+K)', $this->html('one'));
        $this->assertStringContainsString('Válasszon részleget', $this->html('_choose'));
        $this->assertStringContainsString('<title>Árvíztűrő — Unit one</title>', $this->html('one'));
        $this->assertSame('en', app()->getLocale(), 'The language of the user is left alone.');
    }

    /**
     * Whatever is typed into any field appears as text, and never as a part of the page.
     */
    public function test_script_and_odd_characters_stay_text_in_every_field(): void
    {
        $odd = "\"'><script>alert(1)</script><img src=x onerror=alert(1)> {{ 7*7 }} @php \u{202E}ő🙂&amp;\u{0} </title></style>";
        $shown = trim(str_replace("\u{0}", '', $odd)); // browsers drop the zero character
        $address = 'https://example.com/?a="><script>alert(1)</script>&b=\'x\'&c=ő';

        $unit = Unit::create(['name' => $odd, 'short_name' => '"><script>x</script>', 'description' => $odd, 'slug' => 'odd']);
        Make::unit('other');
        Setting::current()->update(['title' => $odd, 'logo_text' => '<script>alert(1)</script>', 'logo_subtext' => '"><img src=x onerror=alert(1)>']);
        $link = Make::link([], ['category_id' => Make::category($odd)->id, 'name' => $odd, 'label' => $odd, 'note' => $odd, 'url' => $address, 'help_url' => $address]);
        $link->units()->attach($unit, ['note' => $odd, 'url' => $address]);
        Make::badge($link, [], ['label' => $odd, 'hint' => $odd, 'url' => $address]);
        Make::badge($link, [], ['label' => $odd, 'hint' => $odd]);
        Make::content(QuickLink::class, [], ['label' => $odd, 'url' => $address]);
        Make::content(FooterLink::class, [], ['label' => $odd, 'url' => $address]);
        Make::content(Message::class, [], ['title' => $odd, 'body' => $odd]);

        $page = $this->page('odd');
        $this->assertSame(1, $page->querySelectorAll('script')->length);
        $this->assertSame('', $page->querySelector('script')->textContent);
        $this->assertSame(1, $page->querySelectorAll('style')->length);
        $this->assertSame(0, $page->querySelectorAll('img:not(.copyright img), iframe, object, [onerror], [onclick], [onload]')->length);

        foreach (['.unit', 'h1', '.card h2', '.note', '[data-badge]', '[data-quick]', '[data-footer]', '[data-message] strong', '[data-message] span'] as $place) {
            $this->assertSame($shown, trim($page->querySelector($place)->textContent), $place);
        }

        foreach (['a.name', '[data-help]', 'a[data-badge]', '[data-quick]', '[data-footer]'] as $place) {
            $this->assertSame($address, $page->querySelector($place)->getAttribute('href'), $place);
        }

        $chooser = HTMLDocument::createFromString($this->html('_choose'), LIBXML_NOERROR);
        $this->assertSame(1, $chooser->querySelectorAll('script')->length);
        $this->assertStringContainsString('<script>alert(1)</script>', $chooser->querySelector('.chooser a')->textContent);
        $this->assertSame($shown, trim($chooser->querySelector('.chooser small')->textContent));
    }

    public function test_page_loads_only_from_its_own_address(): void
    {
        Make::unit('one');
        Make::unit('two');
        Make::contents();

        foreach (['one', 'one_choice', '_choose'] as $name) {
            $page = $this->page($name);
            $loaded = [...$page->querySelectorAll('link[href], script[src], img[src], source, iframe')];
            $this->assertCount(7, $loaded, 'Two icons and typefaces, the style, the script, the icon of the tab, and the logo at the bottom for light and for dark.');

            foreach ($loaded as $element) {
                $path = strtok($element->getAttribute('href') ?? $element->getAttribute('src'), '?');
                $this->assertStringStartsWith('/', $path);
                $this->assertStringStartsNotWith('//', $path);
                $this->assertFileExists(public_path($path));
            }
        }

        // The style sheets load the fonts; those have to be here too, with every address relative to the sheet.
        foreach (['fonts/bootstrap-icons/bootstrap-icons.min.css', ...array_map(fn (Font $font): string => "{$font->folder()}/faces.css", Font::cases())] as $sheet) {
            $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(public_path($sheet)));
            $this->assertStringNotContainsString('@import', $css);
            $this->assertGreaterThan(0, preg_match_all('~url\(["\']?([^"\')?]+)~', $css, $found));

            foreach ($found[1] as $file) {
                $this->assertFileExists(dirname(public_path($sheet))."/{$file}");
            }
        }

        $this->assertStringNotContainsString('url(', (string) file_get_contents(public_path('css/start.css')));
        $this->assertDoesNotMatchRegularExpression('~https?:|//|fetch|XMLHttp~', (string) preg_replace('~^\s*//.*$~m', '', (string) file_get_contents(public_path('js/start.js'))));
    }

    public function test_look_follows_the_settings(): void
    {
        Make::unit('one');
        $this->assertSame('barlow', $this->page('one')->querySelector('body')->getAttribute('data-font'));
        $this->assertNotNull($this->page('one')->querySelector('.logo svg'));

        Setting::current()->update(['header_color' => '#114422', 'accent_color' => '#c08a00', 'page_color' => '#e8f0e0', 'header_gradient' => true, 'font' => 'inter', 'logo' => Picture::address(Pictures::png())]);

        foreach (['one', '_choose'] as $name) {
            $page = $this->page($name);
            $style = $page->querySelector('style')->textContent;

            foreach (['--head:#114422', '--accent:#c08a00', '--page:#e8f0e0'] as $colour) {
                $this->assertStringContainsString("{$colour};", $style);
            }

            $this->assertStringNotContainsString('--head-end:#114422', $style);
            $this->assertSame('inter', $page->querySelector('body')->getAttribute('data-font'));
            $this->assertSame([Picture::address(Pictures::png()), 'erbstart'], [$page->querySelector('.logo img')->getAttribute('src'), $page->querySelector('.logo img')->getAttribute('alt')]);
            $this->assertNull($page->querySelector('.logo svg'));
        }
    }

    public function test_only_the_chosen_typeface_is_loaded_and_each_has_its_licence_and_every_hungarian_letter(): void
    {
        Make::unit('one');

        foreach (Font::cases() as $font) {
            Setting::current()->update(['font' => $font]);
            $sheets = array_map(fn ($link): string => strtok($link->getAttribute('href'), '?'), iterator_to_array($this->page('one')->querySelectorAll('link[rel=stylesheet]')));
            $this->assertSame(["/{$font->folder()}/faces.css"], array_values(preg_grep('/faces/', $sheets)));

            $this->assertStringContainsString('SIL Open Font License', (string) file_get_contents(public_path("{$font->folder()}/OFL.txt")));
            $css = (string) file_get_contents(public_path("{$font->folder()}/faces.css"));
            $this->assertMatchesRegularExpression('/:root \{ --text: [^;]+; --title: [^;]+; \}/', $css);

            foreach ([400, 500, 600] as $weight) {
                // The letters with a double accent are in the second file.
                foreach (['U+0000-00FF', 'U+0100-02BA'] as $range) {
                    $this->assertMatchesRegularExpression("/font-weight: {$weight};[^\n]*unicode-range: ".preg_quote($range).'/', $css, $font->value);
                }
            }
        }

        $this->assertCount(count(Font::cases()), array_unique(array_map(fn (Font $font): string => $font->getLabel().$font->hint(), Font::cases())));
    }

    public function test_text_next_to_the_logo_appears_only_if_there_is_any(): void
    {
        Make::unit('one');
        $texts = fn (string $name): array => $this->texts($this->page($name), '.logo span strong, .logo span small');
        $this->assertNull($this->page('one')->querySelector('.logo span'));

        Setting::current()->update(['logo_text' => 'Sample company', 'logo_subtext' => 'Second line']);
        foreach (['one', 'one_download', '_choose'] as $name) {
            $this->assertSame(['Sample company', 'Second line'], $texts($name));
        }

        Setting::current()->update(['logo_text' => null, 'logo' => Picture::address(Pictures::png())]);
        $this->assertSame(['Second line'], $texts('one'));
        $this->assertRefused(fn () => Setting::current()->update(['logo_text' => str_repeat('x', 61)]));
    }

    public function test_every_colour_of_the_style_sheet_is_reckoned(): void
    {
        $css = (string) file_get_contents(public_path('css/start.css'));
        preg_match_all('/var\((--[a-z-]+)\)/', $css, $used);
        $known = [...array_keys((new Theme)->light()), '--columns', '--text', '--title', '--corner', '--gap'];

        $this->assertSame([], array_values(array_diff($used[1], $known)));
        $this->assertSame(array_keys((new Theme)->light()), array_keys((new Theme)->dark()));
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b/i', $css, 'It would stay the same in dark.');
    }

    /**
     * On every page the same: "erbstart © 2026–2027 er[b]", with the finished logo of erb for light and for dark.
     */
    public function test_line_at_the_bottom_names_the_program_and_its_maker(): void
    {
        Make::unit('one');
        Make::unit('two');

        foreach (['one', 'one_choice', '_choose', 'one_download'] as $name) {
            $line = $this->page($name)->querySelector('footer .copyright');
            $this->assertSame('erbstart © 2026–2027', trim((string) preg_replace('/[\s\x{a0}]+/u', ' ', $line->textContent)), $name);

            $links = [...$line->querySelectorAll('a')];
            $this->assertSame(['https://start.erb.hu', 'https://erb.hu'], array_map(fn ($link): string => $link->getAttribute('href'), $links));
            $this->assertSame([['_blank', 'noopener'], ['_blank', 'noopener']], array_map(fn ($link): array => [$link->getAttribute('target'), $link->getAttribute('rel')], $links));

            $this->assertCount(2, $line->querySelectorAll('img'), 'Nothing else gets in there.');

            foreach (['light', 'dark'] as $index => $mode) {
                $logo = $links[1]->querySelectorAll('img')->item($index);
                $this->assertSame(["on-{$mode}", 'erb'], [$logo->getAttribute('class'), $logo->getAttribute('alt')]);
                $file = public_path("img/erb-on-{$mode}.svg");
                $this->assertSame($name === 'one_download' ? 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents($file)) : "/img/erb-on-{$mode}.svg?v=".substr((string) md5_file($file), 0, 8), $logo->getAttribute('src'));
            }
        }

        // The files as they were made for the look of erb; they may be shown smaller, but not drawn again.
        $this->assertSame(['b634ba78c026465d813665bbb6a3547834c9b4f897dd224231017d32eec75402', '618d898412044bdab68d457d21f3f035e7482e7d497916c073754dadf99a366b'], [hash_file('sha256', public_path('img/erb-on-light.svg')), hash_file('sha256', public_path('img/erb-on-dark.svg'))]);

        // Coloured, it may not be smaller than this, nor fainter than it was made.
        $this->assertSame(1, preg_match('/^\.copyright img \{([^}]*)\}/m', (string) file_get_contents(public_path('css/start.css')), $rule));
        $this->assertStringContainsString('height: 24px;', $rule[1]);
        $this->assertStringNotContainsString('opacity', $rule[1]);
    }

    public function test_visitor_can_switch_between_light_and_dark_unless_the_admin_has_fixed_it(): void
    {
        Make::unit('one');
        $this->assertNotNull($this->page('one')->getElementById('mode'));

        foreach (['light', 'dark'] as $scheme) {
            Setting::current()->update(['color_scheme' => $scheme]);
            $this->assertNull($this->page('one')->getElementById('mode'));
            $this->assertNull($this->page('_choose')->getElementById('mode'));
        }
    }

    public function test_bad_data_that_got_past_the_models_is_not_put_on_the_page(): void
    {
        Make::unit('one', '198.18.2.0/24');
        $link = Make::link();
        $before = $this->html('one');

        foreach ([
            ['links', ['url' => 'javascript:alert(1)']],
            ['links', ['help_url' => 'data:text/html,x']],
            ['settings', ['primary_color' => 'red;}body{display:none']],
            ['settings', ['columns' => 0]],
            ['settings', ['header_color' => '#fff']],
            ['settings', ['font' => 'x" onload="alert(1)']],
            ['settings', ['logo' => 'https://example.com/x.png']],
            ['settings', ['logo' => 'data:image/svg+xml;base64,PHN2Zy8+']],
            ['unit_networks', ['cidr' => '198.18.2']],
        ] as [$table, $values]) {
            $good = (array) DB::table($table)->first(array_keys($values));
            DB::table($table)->update($values);
            $this->assertRefused(fn () => app(Publisher::class)->publish(), json_encode($values));
            $this->assertSame($before, $this->html('one'));
            DB::table($table)->update($good);
        }

        app(Publisher::class)->publish();
        $this->assertSame('https://wiki.example.com', $link->url);
    }

    private function html(string $name): ?string
    {
        $store = app(PageStore::class);

        return $store->page($store->current()['release'], $name);
    }

    private function page(string $name): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->html($name), LIBXML_NOERROR);
    }

    /**
     * @return list<string>
     */
    private function texts(ParentNode $page, string $selector): array
    {
        return array_map(fn ($element): string => trim($element->textContent), iterator_to_array($page->querySelectorAll($selector)));
    }
}
