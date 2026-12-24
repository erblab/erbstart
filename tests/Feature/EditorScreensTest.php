<?php

namespace Tests\Feature;

use App\Enums\Severity;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\FooterLinks\FooterLinkResource;
use App\Filament\Resources\Links\LinkResource;
use App\Filament\Resources\Messages\MessageResource;
use App\Filament\Resources\QuickLinks\QuickLinkResource;
use App\Filament\Resources\Units\UnitResource;
use App\Models\AuditLog;
use App\Models\Badge;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Unit;
use App\StartPage\PageStore;
use Dom\HTMLDocument;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Make;
use Tests\Support\Screens;
use Tests\TestCase;

/**
 * Every menu item of the editor, as an admin.
 */
class EditorScreensTest extends TestCase
{
    use RefreshDatabase;

    private Unit $one;

    private Unit $two;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->one, $this->two] = [Make::unit('one', '192.0.2.0/24'), Make::unit('two')];
        $this->actingAs(Make::admin());
    }

    /**
     * What is typed is there when the panel is opened again, and a second change keeps it too.
     */
    public function test_every_field_of_every_menu_item_comes_back_after_saving(): void
    {
        [$tools, $news] = [Make::category('Tools'), Make::category('News')];
        $one = (string) $this->one->id;

        foreach ([
            [CategoryResource::class, ['title' => 'New', 'icon' => 'telephone-fill', 'column' => 3], ['title' => 'Changed', 'icon' => 'gear', 'column' => 1]],
            [QuickLinkResource::class, ['label' => 'New', 'url' => 'https://a.example.com', 'icon' => 'envelope', 'is_shared' => 0, 'units' => [$one]], ['label' => 'Changed', 'url' => 'https://b.example.com', 'icon' => null, 'is_shared' => true]],
            [FooterLinkResource::class, ['label' => 'New', 'url' => 'mailto:a@example.com', 'icon' => 'envelope', 'is_shared' => true], ['label' => 'Changed', 'url' => 'tel:123', 'icon' => 'telephone', 'is_shared' => 0, 'units' => [$one]]],
            [MessageResource::class, ['title' => 'New', 'body' => "Two\nlines", 'severity' => 'critical', 'starts_on' => '2027-01-10', 'ends_on' => '2027-01-12', 'is_active' => false, 'is_shared' => 0, 'units' => [$one]],
                ['title' => 'Changed', 'body' => null, 'severity' => 'warning', 'starts_on' => null, 'ends_on' => '2027-10-31', 'is_active' => true, 'is_shared' => true]],
            [UnitResource::class, ['name' => 'New', 'short_name' => 'NW', 'slug' => 'new', 'networks' => "198.51.100.0/24\n2001:db8:1::/48", 'download_enabled' => false, 'icon' => 'building', 'description' => 'Papers and letters'], ['name' => 'Changed', 'short_name' => 'CH', 'slug' => 'changed', 'networks' => "2001:db8:1::/48\n203.0.113.0/24", 'download_enabled' => true, 'icon' => null, 'description' => 'Others']],
            [LinkResource::class, ['name' => 'New', 'label' => 'beta', 'url' => 'https://a.example.com', 'help_url' => 'mailto:a@example.com', 'help_text' => "Two\nlines", 'note' => "**Note**\n[x](https://a.example.com)", 'is_highlighted' => true, 'category_id' => $tools->id, 'is_shared' => 0, 'units' => [$one], "own.{$one}.url" => 'https://one.example.com', "own.{$one}.note" => 'Own note'],
                ['name' => 'Changed', 'label' => null, 'url' => null, 'help_url' => 'https://help.example.com', 'help_text' => null, 'note' => null, 'is_highlighted' => false, 'category_id' => $news->id, 'is_shared' => true, "own.{$one}.url" => null, "own.{$one}.note" => 'Other own note']],
        ] as [$resource, $first, $second]) {
            $record = Screens::create($resource, $first);
            $this->assertOnForm($first, $resource, $record);

            Screens::save(Screens::edit(Screens::open($resource), $record)->fillForm($second));
            $this->assertOnForm($second, $resource, $record);

            // A change of a single field leaves all the others as they were.
            $name = array_key_first($second);
            Screens::save(Screens::edit(Screens::open($resource), $record)->fillForm([$name => 'Third']));
            $this->assertOnForm([$name => 'Third'] + $second, $resource, $record);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertOnForm(array $data, string $resource, Model $record): void
    {
        $page = Screens::edit(Screens::open($resource), $record);
        $state = $page->get('mountedActions.0.data');

        foreach ($data as $field => $value) {
            $shown = data_get($state, $field);
            $shown = $shown instanceof Severity ? $shown->value : $shown;
            $this->assertEquals($value, is_bool($value) ? (bool) $shown : $shown, "{$resource} {$field}");
        }
    }

    public function test_short_name_and_networks_of_a_unit_are_kept(): void
    {
        $unit = Screens::create(UnitResource::class, ['name' => 'Workshop', 'short_name' => 'WS', 'slug' => 'ws', 'networks' => " 198.51.100.77/24 \n\n2001:DB8:1::/48, 198.51.100.0/24"]);
        $this->assertSame(['198.51.100.0/24', '2001:db8:1::/48'], $unit->networks()->orderBy('id')->pluck('cidr')->all());
        $this->assertTrue($unit->is(Unit::forAddress('198.51.100.9')));
        $kept = $unit->networks()->where('cidr', '2001:db8:1::/48')->sole()->id;

        Screens::save(Screens::edit(Screens::open(UnitResource::class), $unit)->fillForm(['networks' => "2001:db8:1::/48\n203.0.113.0/25"]));
        $this->assertSame([$kept => '2001:db8:1::/48', $kept + 1 => '203.0.113.0/25'], $unit->networks()->orderBy('id')->pluck('cidr', 'id')->all());
        $this->assertSame(['WS', 'ws'], [$unit->fresh()->short_name, $unit->fresh()->slug]);

        // Mistakes are told next to the field or in a message, and nothing is saved by half.
        $page = Screens::edit(Screens::open(UnitResource::class), $unit)->fillForm(['name' => 'Half', 'networks' => "203.0.113.0/25\n192.0.2.300"])->callMountedAction()->assertHasFormErrors(['networks']);
        $page->fillForm(['networks' => "203.0.113.0/25\n192.0.2.0/24"])->callMountedAction();
        $this->assertStringContainsString('already belongs to "Unit one"', (string) $this->notification()[0]);
        $this->assertSame(['Workshop', 2], [$unit->fresh()->name, $unit->networks()->count()]);

        Screens::save(Screens::edit(Screens::open(UnitResource::class), $unit)->fillForm(['networks' => '']));
        $this->assertSame(0, $unit->networks()->count());
    }

    public function test_address_part_is_suggested_for_a_new_unit_only_until_it_is_written(): void
    {
        $page = Screens::open(UnitResource::class)->mountAction(CreateAction::class)->set('mountedActions.0.data.name', 'Árvíztűrő műhely');
        $this->assertSame('arvizturo-muhely', $page->get('mountedActions.0.data.slug'));

        $page->set('mountedActions.0.data.slug', 'mine')->set('mountedActions.0.data.name', 'Other');
        $this->assertSame('mine', $page->get('mountedActions.0.data.slug'));

        Screens::edit($page = Screens::open(UnitResource::class), $this->one)->set('mountedActions.0.data.name', 'Renamed');
        $this->assertSame('one', $page->get('mountedActions.0.data.slug'), 'The address of a unit in use does not change by itself.');
    }

    /**
     * Two new categories, links into both, then another order: nothing disappears.
     */
    public function test_new_categories_and_their_links_survive_reordering_on_the_screen(): void
    {
        [$first, $second] = [Screens::create(CategoryResource::class, ['title' => 'First', 'column' => 1]), Screens::create(CategoryResource::class, ['title' => 'Second', 'column' => 1])];
        $links = [];
        foreach ([[$first, 'A'], [$first, 'B'], [$second, 'C']] as [$category, $name]) {
            $links[$name] = Screens::create(LinkResource::class, ['name' => $name, 'category_id' => $category->id]);
        }

        Screens::drag(Screens::open(CategoryResource::class), [$second, $first]);
        Screens::drag(Screens::open(LinkResource::class), [$links['C'], $links['B'], $links['A']]);

        $this->assertSame(['Second', 'First'], Category::orderBy('sort_order')->pluck('title')->all());
        $this->assertSame([2, 1], [$first->links()->count(), $second->links()->count()]);
        $this->assertSame(['B', 'A'], $first->links()->orderBy('sort_order')->pluck('name')->all());
        $this->assertMatchesRegularExpression('/Second.*C.*First.*B.*A/s', strip_tags((string) $this->html('one')));
    }

    public function test_reordering_is_logged_and_reaches_the_page_at_once(): void
    {
        $items = array_map(fn (string $label): Model => Screens::create(QuickLinkResource::class, ['label' => $label, 'url' => 'https://example.com']), ['Aaa', 'Bbb', 'Ccc']);
        $from = AuditLog::max('id');

        Screens::drag(Screens::open(QuickLinkResource::class), [$items[1], $items[0], $items[2]]);

        $this->assertMatchesRegularExpression('/Bbb.*Aaa.*Ccc/s', $this->html('one'));
        $this->assertSame([['Bbb', ['Order: 2 → 1']], ['Aaa', ['Order: 1 → 2']]], AuditLog::where('id', '>', $from)->orderBy('id')->get()->map(fn (AuditLog $log): array => [$log->subject_label, $log->changeLines()])->all());
        $this->assertSame(auth()->id(), AuditLog::latest('id')->value('user_id'));
    }

    /**
     * On the page that is still open after dragging, the buttons belong to the right item.
     */
    public function test_editing_and_deleting_after_reordering_without_reloading_hits_the_right_item(): void
    {
        $category = Make::category();
        [$a, $b, $c] = array_map(fn (string $name): Link => Make::link([], ['name' => $name, 'category_id' => $category->id]), ['A', 'B', 'C']);
        $page = Screens::open(LinkResource::class);

        Screens::drag($page, [$c, $a, $b]);
        Screens::drag($page, [$c, $b, $a]);
        $page->call('toggleTableReordering')->assertCanSeeTableRecords([$c, $b, $a], inOrder: true);
        Screens::save(Screens::edit($page, $b)->fillForm(['name' => 'B, changed']));
        $page->callAction(TestAction::make(DeleteAction::class)->table($c));

        $this->assertSame(['A', 'B, changed', 'C'], Link::withTrashed()->orderBy('id')->pluck('name')->all());
        $this->assertSame([false, false, true], Link::withTrashed()->orderBy('id')->get()->map->trashed()->all());
        $page->assertCanSeeTableRecords([$b, $a], inOrder: true)->assertCanNotSeeTableRecords([$c]);
    }

    public function test_reordering_a_filtered_list_moves_nothing_that_is_not_on_it(): void
    {
        $category = Make::category();
        [$a, $b, $c, $d] = array_map(fn (string $name): Link => Make::link([], ['name' => $name, 'category_id' => $category->id]), ['Red a', 'Blue b', 'Red c', 'Blue d']);

        Screens::drag(Screens::open(LinkResource::class)->searchTable('red'), [$c, $a]);

        $this->assertSame(['Red c', 'Blue b', 'Red a', 'Blue d'], Link::orderBy('sort_order')->pluck('name')->all());
    }

    public function test_links_can_only_change_places_within_their_category(): void
    {
        [$one, $two] = [Make::category('One'), Make::category('Two')];
        $link = fn (string $name, Category $category): Link => Make::link([], ['name' => $name, 'category_id' => $category->id]);
        [$a, $b, $c] = [$link('A', $one), $link('B', $one), $link('C', $two)];

        Screens::drag($page = Screens::open(LinkResource::class), [$b, $a, $c]);
        $this->assertNull($this->notification()[0]);
        Screens::drag($page, [$b, $c, $a]);
        $this->assertStringContainsString('To put it into another one, edit the link', (string) $this->notification()[0]);

        $this->assertSame(['B', 'A'], $one->links()->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(['C'], $two->links()->pluck('name')->all());
    }

    /**
     * A shared link with everything on it: opening and saving it changes nothing at all.
     */
    public function test_saving_without_a_change_changes_nothing_and_leaves_no_trace(): void
    {
        [$gone, $category] = [Make::unit('gone'), Make::category()];
        $items = [
            LinkResource::class => [
                Make::link([], ['category_id' => $category->id, 'note' => 'Common', 'help_url' => 'tel:1', 'label' => 'x']),
                Make::link([$this->one, $gone], ['category_id' => $category->id]),
                Make::link([$this->one, $this->two], ['category_id' => $category->id, 'url' => null]),
            ],
            CategoryResource::class => [$category],
            QuickLinkResource::class => [Make::contents()[QuickLink::class], Make::contents([$this->two, $gone])[QuickLink::class]],
            FooterLinkResource::class => [Make::contents([$this->one])[FooterLink::class]],
            MessageResource::class => [Make::content(Message::class, [], ['title' => 'x', 'starts_on' => '2027-03-28', 'ends_on' => '2027-10-31', 'severity' => 'warning', 'is_active' => false])],
            UnitResource::class => [$this->one, $this->two],
        ];
        foreach ($items[LinkResource::class] as $link) {
            $link->is_shared && $link->units()->attach([$this->one->id => ['url' => 'https://one.example.com'], $this->two->id => ['note' => "Own\nnote"], $gone->id => ['note' => 'Gone']]);
            Make::badge($link, [], ['hint' => 'Hint', 'url' => 'https://badge.example.com']);
            Make::badge($link, [$this->two, $gone]);
        }
        $gone->delete();
        $before = Screens::everything();

        foreach ($items as $resource => $records) {
            foreach ($records as $record) {
                Screens::save(Screens::edit(Screens::open($resource), $record));
                $this->assertSame($before, Screens::everything(), "{$resource} {$record->getKey()}");
            }
        }
    }

    public function test_link_with_own_values_and_badges(): void
    {
        $category = Make::category();
        [$one, $two] = [(string) $this->one->id, (string) $this->two->id];
        $link = Screens::create(LinkResource::class, [
            'name' => 'Handbook', 'url' => 'https://a.example.com', 'category_id' => $category->id, 'is_shared' => true,
            "own.{$two}.url" => 'https://two.example.com', "own.{$two}.note" => 'Second floor',
            'badges' => [['label' => 'First', 'url' => null, 'hint' => 'Hint', 'is_shared' => true, 'units' => []], ['label' => 'Second', 'url' => 'https://b.example.com', 'hint' => null, 'is_shared' => 0, 'units' => [$one]]],
        ]);
        $this->assertSame(['https://a.example.com', 'https://two.example.com', null, 'Second floor'], [$link->urlFor($this->one), $link->urlFor($this->two), $link->noteFor($this->one), $link->noteFor($this->two)]);
        $this->assertStringContainsString('Second', $this->html('one'));
        $this->assertStringNotContainsString('b.example.com', $this->html('two'));
        [$first, $second] = $link->badges()->orderBy('sort_order')->get()->all();

        // Another order, one changed, one new, and the ids stay.
        $page = Screens::edit(Screens::open(LinkResource::class), $link);
        [$itemOne, $itemTwo] = array_values($page->get('mountedActions.0.data.badges'));
        $page->set('mountedActions.0.data.badges', ['b' => ['label' => 'Second, changed'] + $itemTwo, 'a' => $itemOne, 'c' => ['label' => 'Third', 'is_shared' => true] + array_fill_keys(['id', 'url', 'hint', 'units'], null)]);
        Screens::save($page);
        $this->assertSame([[$second->id, 'Second, changed'], [$first->id, 'First'], [$second->id + 1, 'Third']], $link->badges()->orderBy('sort_order')->get()->map(fn (Badge $badge): array => [$badge->id, $badge->label])->all());

        // Taken off the form it goes to the trash.
        $page = Screens::edit(Screens::open(LinkResource::class), $link);
        $page->set('mountedActions.0.data.badges', array_slice($page->get('mountedActions.0.data.badges'), 1));
        Screens::save($page);
        $this->assertSoftDeleted($second);
        $this->assertSame(['First', 'Third'], $link->badges()->orderBy('sort_order')->pluck('label')->all());

        // The badge of another link cannot be reached from here.
        $foreign = Make::badge(Make::link(), [], ['label' => 'Foreign']);
        $page = Screens::edit(Screens::open(LinkResource::class), $link)->set('mountedActions.0.data.badges.a', ['id' => $foreign->id, 'label' => 'Hijacked', 'url' => null, 'hint' => null, 'is_shared' => true, 'units' => []]);
        rescue(fn () => $page->callMountedAction(), report: false);
        $this->assertSame('Foreign', $foreign->fresh()->label);

        // From everywhere to a single unit: the other unit's own values are not needed any more, and its page loses the link.
        Screens::save(Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['is_shared' => 0, 'units' => [$one]]));
        $this->assertSame([$this->one->id], $link->assignments()->pluck('unit_id')->all());
        $this->assertStringNotContainsString('Handbook', $this->html('two'));
    }

    /**
     * A browser shows the first option of a list as chosen, so that has to be the value too.
     */
    public function test_new_link_starts_in_the_category_that_the_form_shows(): void
    {
        $second = Make::category('Second');
        $first = Make::category('First');
        Category::reorder([$first->id, $second->id]);

        $link = Screens::create(LinkResource::class, ['name' => 'x']);

        $this->assertSame($first->id, $link->category_id);
    }

    public function test_mistakes_are_shown_next_to_the_field(): void
    {
        $category = Make::category();

        foreach ([
            [LinkResource::class, ['name' => '', 'category_id' => $category->id, 'url' => 'javascript:alert(1)'], ['name', 'url']],
            [LinkResource::class, ['name' => 'x', 'category_id' => null, 'is_shared' => 0, 'units' => []], ['category_id', 'units']],
            [LinkResource::class, ['name' => 'x', 'category_id' => $category->id, "own.{$this->one->id}.url" => 'data:x'], ["own.{$this->one->id}.url"]],
            [CategoryResource::class, ['title' => str_repeat('x', 256), 'icon' => 'x" onclick="'], ['title', 'icon']],
            [QuickLinkResource::class, ['label' => 'x', 'url' => ''], ['url']],
            [FooterLinkResource::class, ['label' => '', 'url' => 'example.com'], ['label', 'url']],
            [MessageResource::class, ['title' => 'x', 'starts_on' => '2027-01-02', 'ends_on' => '2027-01-01'], ['ends_on']],
            [UnitResource::class, ['name' => 'x', 'slug' => 'admin', 'icon' => 'x" onclick="', 'description' => str_repeat('x', 121)], ['slug', 'icon', 'description']],
        ] as [$resource, $data, $fields]) {
            Screens::open($resource)->mountAction(CreateAction::class)->fillForm($data)->callMountedAction()->assertHasFormErrors($fields)->assertActionMounted(CreateAction::class);
        }

        $this->assertSame([0, 1, 2], [Link::count(), Category::count(), Unit::count()]);
    }

    public function test_deleting_goes_to_the_trash_and_a_full_category_stays(): void
    {
        $link = Make::link();
        $this->assertStringContainsString('Wiki', $this->html('one'));

        Screens::open(CategoryResource::class)->callAction(TestAction::make(DeleteAction::class)->table($link->category));
        $this->assertStringContainsString('cannot be deleted because other items still belong to it', (string) $this->notification()[0]);
        $this->assertNotSoftDeleted($link->category);

        Screens::open(LinkResource::class)->callAction(TestAction::make(DeleteAction::class)->table($link));
        $this->assertSoftDeleted($link);
        $this->assertStringNotContainsString('Wiki', $this->html('one'));
    }

    /**
     * Whatever is typed into any text field comes back as the same text, on every screen that shows it.
     */
    public function test_script_and_odd_characters_stay_text_on_every_screen(): void
    {
        $evil = "\"'><b data-evil>x</b><script data-evil>alert(1)</script><img data-evil src=x onerror=alert(1)>&amp;{{ 7*7 }}@php <?php ?> \u{202E}Ő🙂";
        $url = 'https://example.com/?q="><b data-evil>&x=\'1\'';
        $own = "own.{$this->one->id}";
        $sees = function (string $html, string $where): void {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
            $this->assertSame(0, $document->querySelectorAll('[data-evil], [onerror]')->length, $where);
            $this->assertStringNotContainsString('49@php', $html, $where);
        };

        foreach ([
            [CategoryResource::class, ['title' => $evil]],
            [LinkResource::class, ['name' => $evil, 'label' => $evil, 'url' => str_replace(' ', '', $url), 'help_url' => str_replace(' ', '', $url), 'note' => $evil, "{$own}.note" => $evil, "{$own}.url" => str_replace(' ', '', $url), 'badges' => [['label' => $evil, 'hint' => $evil, 'url' => str_replace(' ', '', $url), 'is_shared' => true]]]],
            [QuickLinkResource::class, ['label' => $evil, 'url' => str_replace(' ', '', $url)]],
            [FooterLinkResource::class, ['label' => $evil, 'url' => str_replace(' ', '', $url)]],
            [MessageResource::class, ['title' => $evil, 'body' => $evil]],
            [UnitResource::class, ['name' => $evil, 'short_name' => '"><i data-evil>', 'slug' => 'odd']],
        ] as [$resource, $data]) {
            $record = Screens::create($resource, $data);
            $sees($this->get($resource::getUrl())->assertOk()->getContent(), "list of {$resource}");

            $page = Screens::edit(Screens::open($resource), $record);
            isset($data['badges']) || $this->assertOnForm($data, $resource, $record);
            $panel = implode("\n", data_get($page->effects, 'partials', []));
            $sees($panel, "panel of {$resource}");
            $sees(HTMLDocument::createFromString($panel, LIBXML_NOERROR)->querySelector('[data-html]')->getAttribute('data-html'), "preview of {$resource}");
            $sees($this->html('one'), "start page after {$resource}");
            $sees($this->html('odd'), "start page of the odd unit after {$resource}");
        }

        Link::sole()->delete();
        $sees($this->get('/admin/trash')->assertOk()->getContent(), 'trash');
        $sees($this->get('/admin/log')->assertOk()->getContent(), 'log');
    }

    public function test_search_finds_without_accents_and_capitals(): void
    {
        $category = Make::category('Nyomtatványok');
        $link = Make::link([], ['name' => 'Árvíztűrő TÜKÖRFÚRÓGÉP', 'category_id' => $category->id, 'note' => 'Őrült']);
        $link->units()->attach($this->one, ['note' => 'Földszint']);
        Make::badge($link, [], ['label' => 'Útmutató']);
        $other = Make::link([], ['name' => 'Other']);

        foreach (['arvizturo', 'ÁRVÍZTŰRŐ', 'tukorfurogep arviz', 'orult', 'utmutato', 'foldszint', 'nyomtatvany', 'WIKI.example'] as $search) {
            $page = Screens::open(LinkResource::class)->searchTable($search)->assertCanSeeTableRecords([$link]);
            $search === 'WIKI.example' || $page->assertCanNotSeeTableRecords([$other]);
        }

        Screens::open(LinkResource::class)->searchTable('nothing like this')->assertCountTableRecords(0);
        Screens::open(CategoryResource::class)->searchTable('nyomtatvanyok')->assertCountTableRecords(1);
        Screens::open(UnitResource::class)->searchTable('192.0.2')->assertCanSeeTableRecords([$this->one])->assertCanNotSeeTableRecords([$this->two]);
        Make::contents();
        foreach ([[QuickLinkResource::class, 'MAIL'], [FooterLinkResource::class, 'abóut'], [MessageResource::class, 'maintenance']] as [$resource, $search]) {
            Screens::open($resource)->searchTable($search)->assertCountTableRecords(1)->searchTable('xyz')->assertCountTableRecords(0);
        }
    }

    public function test_links_can_be_filtered_by_category_and_unit(): void
    {
        [$shared, $one, $two] = [Make::link(), Make::link([$this->one]), Make::link([$this->two])];

        Screens::open(LinkResource::class)->filterTable('unit', (string) $this->one->id)->assertCanSeeTableRecords([$shared, $one])->assertCanNotSeeTableRecords([$two])
            ->resetTableFilters()->filterTable('category_id', (string) $two->category_id)->assertCanSeeTableRecords([$two])->assertCanNotSeeTableRecords([$shared, $one]);
    }

    /**
     * At home there is one unit: nothing asks which one, and everything is common.
     */
    /**
     * A cell that opens the item is a button, and a button without a word says nothing to a screen reader.
     */
    public function test_every_button_of_the_lists_has_a_name_even_where_there_is_nothing(): void
    {
        Make::link([], ['url' => null]);
        Make::contents([Unit::query()->firstOrFail()]);
        Make::content(QuickLink::class, [], ['label' => 'Plain', 'url' => 'https://example.com']);
        Make::content(FooterLink::class, [], ['label' => 'Plain', 'url' => 'https://example.com']);
        Make::content(Message::class, [], ['title' => 'Plain']);
        Unit::create(['name' => 'Plain', 'slug' => 'plain']);
        Make::link()->delete();
        $this->actingAs(Make::admin());
        Make::editor();

        foreach (['links', 'categories', 'quick-links', 'footer-links', 'messages', 'units', 'users', 'trash'] as $list) {
            $page = HTMLDocument::createFromString((string) $this->get("/admin/{$list}")->assertOk()->getContent(), LIBXML_NOERROR);
            $buttons = [...$page->querySelectorAll('table button, table a')];
            $this->assertNotSame([], $buttons, $list);

            foreach ($buttons as $button) {
                $name = trim($button->textContent).$button->getAttribute('aria-label').$button->querySelector('[aria-label]')?->getAttribute('aria-label');
                $this->assertNotSame('', $name, "{$list}: ".$button->closest('td, th')?->getAttribute('wire:key'));
            }
        }
    }

    public function test_with_a_single_unit_there_is_nothing_to_choose(): void
    {
        $this->two->forceDelete();
        $category = Make::category();

        Screens::open(LinkResource::class)->mountAction(CreateAction::class)->assertMountedActionModalDontSee(['Who sees it', 'Different in a unit', 'Visible wherever the link is']);
        $link = Screens::create(LinkResource::class, ['name' => 'x', 'category_id' => $category->id]);
        $this->assertTrue($link->is_shared);

        // Something that was assigned to the unit earlier keeps it.
        $assigned = Make::link([$this->one]);
        Screens::save(Screens::edit(Screens::open(LinkResource::class), $assigned)->fillForm(['name' => 'Changed']));
        $this->assertSame([false, [$this->one->id]], [$assigned->fresh()->is_shared, $assigned->assignments()->pluck('unit_id')->all()]);

        // So does an own value given while there were more units.
        $link->units()->attach($this->one, ['note' => 'Own']);
        Screens::save(Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['name' => 'Changed too']));
        $this->assertSame(['Changed too', 'Own'], [$link->fresh()->name, $link->fresh()->noteFor($this->one)]);
    }

    public function test_without_any_unit_the_screens_still_work(): void
    {
        $this->one->networks()->delete();
        $this->one->forceDelete();
        $this->two->forceDelete();

        Screens::open(LinkResource::class)->assertSee('has to add a category first');
        $category = Screens::create(CategoryResource::class, ['title' => 'First']);
        Screens::create(LinkResource::class, ['name' => 'x', 'category_id' => $category->id]);
        $this->assertTrue(Link::sole()->is_shared);
    }

    public function test_admin_page_leads_to_the_links(): void
    {
        $this->get('/admin')->assertRedirect('http://localhost/admin/links');
        $this->get('/admin/links')->assertSeeInOrder(['Links', 'Categories', 'Quick links', 'Messages', 'Footer links', 'Units', 'System', 'Users', 'Network check', 'Log', 'Trash']);
    }

    private function html(string $unit): string
    {
        $store = new PageStore($this->pages);

        return (string) $store->page((string) ($store->current()['release'] ?? ''), $unit);
    }

    /**
     * The headings stay while ordering: a link can only move within its category.
     */
    public function test_categories_stay_visible_while_ordering_links(): void
    {
        [$one, $two] = [Make::category('Red things'), Make::category('Blue things')];
        [$a, $b] = [Make::link([], ['name' => 'A', 'category_id' => $one->id]), Make::link([], ['name' => 'B', 'category_id' => $two->id])];

        $page = Screens::open(LinkResource::class)->call('toggleTableReordering');

        $this->assertMatchesRegularExpression('/Red things.*A.*Blue things.*B/s', strip_tags($page->html()));
        $this->assertSame(2, preg_match_all('/class="[^"]*fi-ta-group-header-row/', $page->html()));
        Screens::open(CategoryResource::class)->call('toggleTableReordering')->assertSee('Column 1');
    }

    public function test_list_tells_where_a_link_is_different(): void
    {
        [$same, $different] = [Make::link(), Make::link()];
        $this->one->update(['short_name' => 'ONE']);
        $different->units()->attach([$this->one->id => ['url' => 'https://one.example.com'], $this->two->id => ['note' => 'Second floor']]);
        // Only an assignment, nothing of its own.
        $assigned = Make::link([$this->one]);

        Screens::open(LinkResource::class)
            ->assertTableColumnStateSet('different', ['ONE', 'Unit two'], $different)
            ->assertTableColumnStateSet('different', null, $same)
            ->assertTableColumnStateSet('different', null, $assigned);
    }

    public function test_menu_of_the_user_tells_who_is_logged_in(): void
    {
        $page = $this->get('/admin/links');

        // In the menu of the user, so that it takes no place from the page.
        $menu = HTMLDocument::createFromString((string) $page->getContent(), LIBXML_NOERROR)->querySelector('.fi-user-menu .fi-dropdown-panel');
        $this->assertStringContainsString(auth()->user()->name, $menu->textContent);
        $this->assertStringContainsString(auth()->user()->username.' · Admin', $menu->textContent);
    }

    public function test_word_about_saving_leads_to_a_page_where_the_item_is(): void
    {
        $category = Make::category();
        $link = Screens::create(LinkResource::class, ['name' => 'New', 'category_id' => $category->id, 'is_shared' => 0, 'units' => [(string) $this->two->id]]);
        $this->assertSame('/two', $this->viewAddress());

        Screens::save(Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['is_shared' => true]));
        $this->assertSame('/one', $this->viewAddress());

        Screens::save(Screens::edit(Screens::open(UnitResource::class), $this->two)->fillForm(['name' => 'Renamed']));
        $this->assertSame('/two', $this->viewAddress());

        Unit::query()->get()->each->delete();
        Screens::create(CategoryResource::class, ['title' => 'Nowhere to see it']);
        $this->assertNull($this->viewAddress());
    }

    /**
     * Where the last message on the screen leads to.
     */
    private function viewAddress(): ?string
    {
        app(NotificationMailbox::class)->flush();
        $list = new Notifications;
        $list->mount();
        $list->pullNotifications();

        return ($list->notifications->last()?->getActions()[0] ?? null)?->getUrl();
    }
}
