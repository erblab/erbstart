<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\FooterLinks\FooterLinkResource;
use App\Filament\Resources\Links\LinkResource;
use App\Filament\Resources\Messages\MessageResource;
use App\Filament\Resources\QuickLinks\QuickLinkResource;
use App\Filament\Resources\Units\UnitResource;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Tests\Support\Make;
use Tests\Support\Screens;
use Tests\TestCase;

/**
 * The screens as an editor of a single unit sees them, and what happens to requests that go around them.
 */
class EditorRoleScreensTest extends TestCase
{
    use RefreshDatabase;

    private const CONTENT = [Link::class => LinkResource::class, QuickLink::class => QuickLinkResource::class, FooterLink::class => FooterLinkResource::class, Message::class => MessageResource::class];

    private Unit $own;

    private Unit $other;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->own, $this->other] = [Make::unit('own'), Make::unit('other')];
        $this->editor = Make::editor($this->own);
    }

    public function test_menu_has_only_what_an_editor_can_use(): void
    {
        $this->actingAs($this->editor);

        $page = $this->get('/admin/links')->assertOk()->assertSeeInOrder(['Links', 'Quick links', 'Messages', 'Footer links', 'System', 'Trash']);
        foreach (['Categories', 'Users', 'Log', 'Network check'] as $hidden) {
            $page->assertDontSee("<span class=\"fi-sidebar-item-label\">{$hidden}", escape: false);
        }
        $this->assertStringNotContainsString('/admin/units', (string) $page->getContent());

        foreach (['categories', 'units', 'users', 'log', 'network-check'] as $path) {
            $this->get("/admin/{$path}")->assertForbidden();
        }
        Screens::open(CategoryResource::class)->assertForbidden();
        Screens::open(UnitResource::class)->assertForbidden();
    }

    public function test_editor_without_a_unit_gets_an_empty_menu_and_no_error(): void
    {
        $this->actingAs(Make::editor());

        $this->get('/admin')->assertRedirect('http://localhost/admin/trash');
        $this->get('/admin/links')->assertForbidden();
    }

    public function test_list_has_what_the_own_visitors_see_and_only_possible_actions(): void
    {
        [$shared, $mine, $both, $foreign] = [Make::contents(), Make::contents([$this->own]), Make::contents([$this->own, $this->other]), Make::contents([$this->other])];
        $this->actingAs($this->editor);

        foreach (self::CONTENT as $model => $resource) {
            $page = Screens::open($resource)->assertCanSeeTableRecords([$shared[$model], $mine[$model], $both[$model]])->assertCanNotSeeTableRecords([$foreign[$model]]);

            foreach ([EditAction::class, DeleteAction::class] as $action) {
                $page->assertActionVisible(TestAction::make($action)->table($mine[$model]));
                $page->assertActionHidden(TestAction::make($action)->table($shared[$model]))->assertActionHidden(TestAction::make($action)->table($both[$model]));
            }
        }

        $page = Screens::open(LinkResource::class)->assertActionHidden(TestAction::make('own')->table($mine[Link::class]));
        $page->assertActionVisible(TestAction::make('own')->table($shared[Link::class]))->assertActionVisible(TestAction::make('own')->table($both[Link::class]));
    }

    public function test_editor_writes_the_own_content_on_the_screens(): void
    {
        $category = Make::category();
        $own = (string) $this->own->id;
        $this->actingAs($this->editor);

        // Nothing asks whether it is common, and the single own unit is already chosen.
        $page = Screens::open(LinkResource::class)->mountAction(CreateAction::class)->assertMountedActionModalDontSee(['Every unit', 'Unit other']);
        $this->assertSame([$own], $page->get('mountedActions.0.data.units'));

        $link = Screens::create(LinkResource::class, ['name' => 'Mine', 'category_id' => $category->id, 'badges' => [['label' => 'Badge', 'is_shared' => true]]]);
        $this->assertSame([false, [$this->own->id], ['Badge']], [$link->is_shared, $link->assignments()->pluck('unit_id')->all(), $link->badges()->pluck('label')->all()]);

        foreach ([[QuickLinkResource::class, ['label' => 'Mine', 'url' => 'https://a.example.com'], 'label'], [FooterLinkResource::class, ['label' => 'Mine', 'url' => 'https://a.example.com'], 'label'], [MessageResource::class, ['title' => 'Mine'], 'title'], [LinkResource::class, ['name' => 'Mine too', 'category_id' => $category->id], 'name']] as [$resource, $data, $field]) {
            $item = Screens::create($resource, $data);
            $this->assertSame([$this->own->id], $item->assignments()->pluck('unit_id')->all(), $resource);
            Screens::save(Screens::edit($page = Screens::open($resource), $item)->fillForm([$field => 'Changed']));
            $this->assertSame('Changed', $item->fresh()->getAttribute($field));
            $page->callAction(TestAction::make(DeleteAction::class)->table($item));
            $this->assertSoftDeleted($item);
        }
    }

    public function test_editor_gives_the_own_note_on_a_common_link(): void
    {
        $shared = Make::link([], ['note' => 'Common']);
        $shared->units()->attach($this->other, ['note' => 'Of the other']);
        $both = Make::link([$this->own, $this->other]);
        $note = "own.{$this->own->id}.note";
        $this->actingAs($this->editor);

        foreach ([$shared, $both] as $link) {
            // Opening and saving it changes nothing.
            $before = Screens::everything();
            Screens::save(Screens::edit(Screens::open(LinkResource::class), $link, 'own'));
            $this->assertSame($before, Screens::everything());

            $page = Screens::edit(Screens::open(LinkResource::class), $link, 'own')->assertMountedActionModalSee(['Unit own', $link->name])->assertMountedActionModalDontSee(['Unit other', 'Address']);
            Screens::save($page->fillForm([$note => 'Ours']));
            $this->assertSame(['Ours', false], [$link->fresh()->noteFor($this->own), $link->fresh()->noteFor($this->other) === 'Ours']);

            Screens::save(Screens::edit(Screens::open(LinkResource::class), $link, 'own')->fillForm([$note => null]));
            $this->assertSame($link->note, $link->fresh()->noteFor($this->own));
            $this->assertTrue(Link::visibleIn($this->own)->whereKey($link->id)->exists());
        }

        $this->assertSame('Of the other', $shared->fresh()->noteFor($this->other));
        // Back to the common one, the row of the shared link is not needed any more; that of the assigned link is.
        $this->assertSame([[$this->other->id], [$this->own->id, $this->other->id]], [$shared->assignments()->pluck('unit_id')->all(), $both->assignments()->pluck('unit_id')->all()]);
    }

    public function test_address_given_by_the_admin_stays_when_the_editor_changes_the_note(): void
    {
        $link = Make::link();
        $link->units()->attach($this->own, ['url' => 'https://own.example.com', 'note' => 'Before']);
        $this->actingAs($this->editor);

        foreach (['After', null] as $note) {
            Screens::save(Screens::edit(Screens::open(LinkResource::class), $link, 'own')->fillForm(["own.{$this->own->id}.note" => $note]));
            $this->assertSame(['https://own.example.com', $note], [$link->fresh()->urlFor($this->own), $link->fresh()->noteFor($this->own)]);
        }
    }

    public function test_list_marks_only_the_own_differences(): void
    {
        $link = Make::link();
        $link->units()->attach([$this->own->id => ['note' => 'Ours'], $this->other->id => ['url' => 'https://other.example.com']]);
        $this->actingAs($this->editor);

        Screens::open(LinkResource::class)->assertTableColumnStateSet('different', ['Unit own'], $link);
    }

    public function test_editor_orders_only_the_own_content(): void
    {
        $category = Make::category();
        $link = fn (array $units, string $name): Link => Make::link($units, ['category_id' => $category->id, 'name' => $name]);
        [$one, $shared, $two, $both] = [$link([$this->own], 'One'), $link([], 'Shared'), $link([$this->own], 'Two'), $link([$this->own, $this->other], 'Both')];
        $shared->units()->attach($this->own, ['note' => 'Ours']);
        $this->actingAs($this->editor);

        $page = Screens::open(LinkResource::class)->call('toggleTableReordering')->assertCanSeeTableRecords([$one, $two], inOrder: true)->assertCanNotSeeTableRecords([$shared, $both]);
        Screens::drag($page, [$two, $shared, $one]);

        $this->assertSame(['Two', 'Shared', 'One', 'Both'], Link::orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(2, AuditLog::where('user_id', $this->editor->id)->count());
    }

    /**
     * Requests that the screens would never send, on the content of another unit and on common content.
     */
    public function test_requests_around_the_screens_change_nothing(): void
    {
        $sets = [Make::contents(), Make::contents([$this->other]), Make::contents([$this->own, $this->other])];
        $mine = Make::contents([$this->own]);
        $foreignBadge = Make::badge($sets[1][Link::class], [], ['label' => 'Foreign']);
        $category = $mine[Link::class]->category;
        $before = Screens::everything();
        $this->actingAs($this->editor);

        foreach (self::CONTENT as $model => $resource) {
            foreach ($sets as $contents) {
                $item = $contents[$model];
                $field = $model === Link::class ? 'name' : ($model === Message::class ? 'title' : 'label');

                foreach (['edit', 'delete', 'forceDelete', 'restore', 'nothing'] as $action) {
                    $this->attempt(fn () => Screens::open($resource)->call('mountAction', $action, [], ['table' => true, 'recordKey' => (string) $item->id])->set("mountedActions.0.data.{$field}", 'Hijacked')->call('callMountedAction'));
                    $this->attempt(fn () => Screens::open($resource)->call('mountTableAction', $action, (string) $item->id)->call('callMountedAction'));
                }

                // The panel of an own item is open, and then it is turned to the other one.
                $this->attempt(fn () => Screens::edit(Screens::open($resource), $mine[$model])->set('mountedActions.0.context.recordKey', (string) $item->id)->set("mountedActions.0.data.{$field}", 'Hijacked')->call('callMountedAction'));

                $this->attempt(fn () => Screens::open($resource)->call('toggleTableReordering')->call('reorderTable', [(string) $item->id, (string) $mine[$model]->id]));
                $this->attempt(fn () => Screens::open($resource)->call('updateTableColumnState', $field, (string) $item->id, 'Hijacked'));
                $this->attempt(fn () => Screens::open($resource)->set('isTableReordering', true)->set('shownOrder', ["{$item->id}:0"])->call('reorderTable', [(string) $item->id]));
            }

            // Own content, but made visible elsewhere.
            foreach ([['is_shared' => true], ['is_shared' => '1', 'units' => []], ['units' => [(string) $this->other->id]], ['units' => [(string) $this->own->id, (string) $this->other->id]]] as $forged) {
                $this->attempt(fn () => $this->forge(Screens::edit(Screens::open($resource), $mine[$model]), $forged));
                $this->attempt(fn () => $this->forge(Screens::open($resource)->mountAction(CreateAction::class), $forged));
            }
        }

        $own = "own.{$this->other->id}";
        foreach ([["{$own}.url" => 'https://evil.example.com'], ["{$own}.note" => 'x'], ["own.{$this->own->id}.url" => 'https://evil.example.com'], ['name' => 'Hijacked'], ['units' => []], ['is_shared' => false]] as $forged) {
            foreach ([$sets[0][Link::class], $sets[2][Link::class]] as $common) {
                $this->attempt(fn () => $this->forge(Screens::edit(Screens::open(LinkResource::class), $common, 'own'), $forged));
            }
        }

        // A badge of someone else's link put on the own form.
        $this->attempt(fn () => $this->forge(Screens::edit(Screens::open(LinkResource::class), $mine[Link::class]), ['badges' => ['x' => ['id' => $foreignBadge->id, 'label' => 'Hijacked', 'url' => null, 'hint' => null, 'is_shared' => true, 'units' => []]]]));
        $this->attempt(fn () => $this->forge(Screens::edit(Screens::open(LinkResource::class), $mine[Link::class]), ['known_badges' => [$foreignBadge->id], 'badges' => []]));

        foreach ([CategoryResource::class => $category, UnitResource::class => $this->own] as $resource => $item) {
            $this->attempt(fn () => Screens::open($resource)->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => (string) $item->id])->call('callMountedAction'));
            $this->attempt(fn () => Screens::open($resource)->call('mountAction', 'create')->set('mountedActions.0.data', ['title' => 'x', 'name' => 'x', 'slug' => 'x', 'column' => 1])->call('callMountedAction'));
        }

        $after = Screens::everything();
        $this->assertSame($before, $after);
        $this->assertSame([1, 2], [Category::where('title', $category->title)->whereKey($category->id)->count(), Unit::count()]);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function forge(Testable $page, array $state): void
    {
        foreach ($state as $field => $value) {
            $page->set("mountedActions.0.data.{$field}", $value);
        }

        $page->call('callMountedAction');
    }

    private function attempt(callable $request): void
    {
        rescue($request, report: false);
        // Every request is a new one for the server.
        $this->actingAs($this->editor->fresh());
    }
}
