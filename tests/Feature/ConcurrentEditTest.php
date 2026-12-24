<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\FooterLinks\FooterLinkResource;
use App\Filament\Resources\Links\LinkResource;
use App\Filament\Resources\Messages\MessageResource;
use App\Filament\Resources\QuickLinks\QuickLinkResource;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Support\Make;
use Tests\Support\Screens;
use Tests\TestCase;

/**
 * Two people editing the same record, or putting the same list in order.
 */
class ConcurrentEditTest extends TestCase
{
    use RefreshDatabase;

    private const TITLE = 'Someone else has changed it in the meantime, so it is not saved yet';

    private User $me;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = Make::admin(['name' => 'Myself']);
        $this->other = Make::admin(['name' => 'Someone Else']);
    }

    public function test_save_stops_keeps_what_was_typed_and_refreshes_the_rest(): void
    {
        $user = Make::editor();
        $this->actingAs($this->me);
        $page = Livewire::test(ManageUsers::class)->mountAction(TestAction::make(EditAction::class)->table($user))->fillForm(['name' => 'My version']);

        $this->byOther(fn () => User::find($user->id)->update(['name' => 'Their version', 'username' => 'their.name']));

        $page->callMountedAction()->assertActionMounted(TestAction::make(EditAction::class)->table($user));
        [$title, $body] = $this->notification();
        $this->assertSame(self::TITLE, $title);
        foreach (['Someone Else', 'Their version', 'their.name', 'yours will be kept: Name.'] as $text) {
            $this->assertStringContainsString($text, $body);
        }
        $this->assertSame('Their version', $user->fresh()->name);
        $page->assertSchemaStateSet(['name' => 'My version', 'username' => 'their.name']);

        // The second save is a decision already: my name stays, and the other's user name is not lost either.
        $page->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame(['My version', 'their.name'], [$user->fresh()->name, $user->fresh()->username]);
    }

    public function test_change_of_the_units_counts_too(): void
    {
        [$one, $two] = [Make::unit('one'), Make::unit('two')];
        $user = Make::editor($one);
        $this->actingAs($this->me);
        $page = Livewire::test(ManageUsers::class)->mountAction(TestAction::make(EditAction::class)->table($user))->fillForm(['name' => 'My version']);

        $this->byOther(fn () => User::find($user->id)->units()->sync([$two->id]));

        $page->callMountedAction();
        $this->assertSame(self::TITLE, $this->notification()[0]);
        $page->callMountedAction()->assertHasNoFormErrors();

        $this->assertSame([[$two->id], 'My version'], [$user->unitIds(), $user->fresh()->name]);
    }

    public function test_save_goes_through_when_nobody_else_touched_it(): void
    {
        $user = Make::editor();
        $bystander = Make::editor();
        $this->actingAs($this->me);
        $page = Livewire::test(ManageUsers::class)->mountAction(TestAction::make(EditAction::class)->table($user))->fillForm(['name' => 'My version']);

        $this->byOther(fn () => $bystander->update(['name' => 'x']));

        $page->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame('My version', $user->fresh()->name);
        $this->assertSame('Saved', $this->notification()[0]);

        // Closing the panel without saving needs no word either.
        $page->mountAction(TestAction::make(EditAction::class)->table($user))->call('unmountAction');
        $this->assertNull($this->notification()[0]);
    }

    /**
     * The other one is quicker by a moment: the deletion gets the write lock first.
     */
    public function test_item_deleted_while_waiting_for_the_write_lock_is_not_saved(): void
    {
        $link = Make::link();
        $this->actingAs($this->me);
        $page = Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['name' => 'My version']);
        $isDone = false;
        Event::listen(function (TransactionBeginning $event) use (&$isDone, $link): void {
            // The first one is the saving itself; the others are the preview.
            if (! $isDone && collect(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))->contains('function', 'callMountedAction')) {
                $isDone = true;
                $this->byOther(fn () => Link::find($link->id)->delete());
            }
        });

        $page->callMountedAction();
        $this->assertTrue($isDone);
        $this->assertStringContainsString('has been moved to the trash in the meantime', (string) $this->notification()[0]);
        $this->assertSame(['Wiki', true], [$link->fresh()->name, $link->fresh()->trashed()]);
    }

    public function test_item_moved_to_the_trash_in_the_meantime_is_not_saved(): void
    {
        $link = Make::link();
        $this->actingAs($this->me);
        $page = Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['name' => 'My version']);

        $this->byOther(fn () => Link::find($link->id)->delete());

        $page->callMountedAction();
        $this->assertSame('This item has been moved to the trash in the meantime, so it cannot be saved', $this->notification()[0]);
        $this->assertSame('Wiki', $link->fresh()->name);

        // It turns out while typing too, not only at saving.
        $link->fresh()->restore();
        $page = Screens::edit(Screens::open(LinkResource::class), $link);
        $this->byOther(fn () => Link::find($link->id)->delete());
        $page->set('mountedActions.0.data.name', 'My version')->assertActionNotMounted();
        $this->assertSame('This item has been moved to the trash in the meantime, so it cannot be saved', $this->notification()[0]);
    }

    public function test_link_that_became_common_in_the_meantime_is_not_saved_by_an_editor(): void
    {
        $unit = Make::unit('one');
        $link = Make::link([$unit]);
        $this->actingAs(Make::editor($unit));
        $page = Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['name' => 'Mine']);

        $this->byOther(fn () => $link->update(['is_shared' => true]));

        $page->callMountedAction();
        $this->assertStringContainsString('you may not change it any more', $this->notification()[1]);
        $this->assertSame('Wiki', $link->fresh()->name);
    }

    public function test_two_editors_on_a_link_and_the_other_name_stays_hidden(): void
    {
        $unit = Make::unit('one');
        $link = Make::link([$unit]);
        [$me, $colleague] = [Make::editor($unit), Make::editor($unit)];
        $this->actingAs($me);
        $page = Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['note' => 'Mine']);

        $this->byOther(fn () => Link::find($link->id)->update(['name' => 'Handbook']), $colleague);

        $page->callMountedAction();
        [$title, $body] = $this->notification();
        $this->assertSame(self::TITLE, $title);
        $this->assertStringContainsString('Another user', $body);
        $this->assertStringContainsString('Name: Wiki → Handbook', $body);
        foreach ([$colleague->name, $colleague->username] as $hidden) {
            $this->assertStringNotContainsString($hidden, $body);
        }

        $page->callMountedAction();
        $this->assertSame(['Handbook', 'Mine'], [$link->fresh()->name, $link->fresh()->note]);
    }

    public function test_missing_or_damaged_lock_does_not_let_the_save_through(): void
    {
        $user = Make::editor();
        $this->actingAs($this->me);

        foreach ([null, 'x', ['version' => 'x', 'fields' => 'x']] as $lock) {
            $page = Livewire::test(ManageUsers::class)->mountAction(TestAction::make(EditAction::class)->table($user))->fillForm(['name' => 'My version']);
            $page->set('mountedActions.0.data._lock', $lock)->callMountedAction();
            $this->assertSame(self::TITLE, $this->notification()[0]);
            $this->assertNotSame('My version', $user->fresh()->name);
        }
    }

    public function test_typed_text_is_shown_as_text_in_the_warning(): void
    {
        $user = Make::editor();
        $this->actingAs($this->me);
        $page = Livewire::test(ManageUsers::class)->mountAction(TestAction::make(EditAction::class)->table($user))->fillForm(['name' => 'x']);
        $this->byOther(fn () => User::find($user->id)->update(['name' => '<img src=x onerror=alert(1)>']));

        $page->callMountedAction();
        $html = $this->notification()[2];
        $this->assertStringContainsString('&lt;img', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    /**
     * One changes the first field, the other the second one meanwhile. The second save is warned, and both changes stay.
     */
    public function test_every_menu_item_warns_and_loses_nothing(): void
    {
        $contents = Make::contents();
        $unit = Make::unit('one', '192.0.2.0/24');
        Make::unit('two');
        $cases = [
            [CategoryResource::class, Make::category('Old'), ['title' => 'Mine'], ['icon' => 'gear']],
            [QuickLinkResource::class, $contents[QuickLink::class], ['label' => 'Mine'], ['url' => 'https://theirs.example.com']],
            [FooterLinkResource::class, $contents[FooterLink::class], ['label' => 'Mine'], ['icon' => 'gear']],
            [MessageResource::class, $contents[Message::class], ['title' => 'Mine'], ['ends_on' => '2027-10-31']],
            [LinkResource::class, $contents[Link::class], ['name' => 'Mine'], ['is_highlighted' => true]],
            [UnitResource::class, $unit, ['name' => 'Mine'], ['short_name' => 'TH']],
        ];
        $this->assertEqualsCanonicalizing(Screens::RESOURCES, array_column($cases, 0));
        $this->actingAs($this->me);

        foreach ($cases as [$resource, $record, $mine, $theirs]) {
            $page = Screens::edit(Screens::open($resource), $record)->fillForm($mine);
            $this->byOther(fn () => $record::find($record->id)->update($theirs));

            $page->callMountedAction()->assertActionMounted(TestAction::make(EditAction::class)->table($record));
            $this->assertSame(self::TITLE, $this->notification()[0], $resource);
            $this->assertDatabaseMissing($record->getTable(), ['id' => $record->id, ...$mine]);

            Screens::save($page);
            $this->assertDatabaseHas($record->getTable(), ['id' => $record->id, ...$mine, ...$theirs]);
        }
    }

    public function test_units_networks_and_own_values_changed_by_someone_else_stay(): void
    {
        [$one, $two] = [Make::unit('one', '192.0.2.0/24'), Make::unit('two')];
        $link = Make::link([$one]);
        $shared = Make::link();
        $shared->units()->attach($two, ['note' => 'Before']);
        $this->actingAs($this->me);

        $page = Screens::edit(Screens::open(UnitResource::class), $one)->fillForm(['name' => 'Mine']);
        $this->byOther(fn () => $one->networks()->create(['cidr' => '198.51.100.0/24']));
        $page->callMountedAction();
        $this->assertStringContainsString('Networks: +198.51.100.0/24', $this->notification()[1]);
        Screens::save($page);
        $this->assertSame(['Mine', 2], [$one->fresh()->name, $one->networks()->count()]);

        $page = Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['name' => 'Mine']);
        $this->byOther(fn () => $link->units()->attach($two, ['url' => 'https://theirs.example.com']));
        $page->callMountedAction();
        $this->assertStringContainsString('+Unit two (Address: https://theirs.example.com)', $this->notification()[1]);
        Screens::save($page);
        $this->assertSame(['Mine', 'https://theirs.example.com'], [$link->fresh()->name, $link->fresh()->urlFor($two)]);

        $page = Screens::edit(Screens::open(LinkResource::class), $shared)->fillForm(['name' => 'Mine too']);
        $this->byOther(fn () => $shared->assignments()->sole()->update(['note' => 'After']));
        $page->callMountedAction();
        $this->assertStringContainsString('Note: Before → After', $this->notification()[1]);
        Screens::save($page);
        $this->assertSame(['Mine too', 'After'], [$shared->fresh()->name, $shared->fresh()->noteFor($two)]);

        // If both have written the same field of a unit, the message tells which field of which unit it is.
        $page = Screens::edit(Screens::open(LinkResource::class), $shared)->fillForm(["own.{$two->id}.note" => 'Mine']);
        $this->byOther(fn () => $shared->assignments()->sole()->update(['note' => 'Theirs']));
        $page->callMountedAction();
        $this->assertStringContainsString('yours will be kept: Unit two: Note.', $this->notification()[1]);
    }

    public function test_badges_of_both_stay(): void
    {
        $unit = Make::unit('one');
        $link = Make::link();
        $old = Make::badge($link, [], ['label' => 'Old']);
        $this->actingAs($this->me);
        $labels = fn (): array => $link->badges()->orderBy('sort_order')->pluck('label')->all();
        $new = ['id' => null, 'label' => 'Mine', 'url' => null, 'hint' => null, 'is_shared' => true, 'units' => []];

        // I only change the name: their badge appears on my form.
        $page = Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['name' => 'Renamed']);
        $this->byOther(function () use ($link, $old): void {
            Make::badge($link, [], ['label' => 'Theirs']);
            $old->update(['label' => 'Old, changed']);
        });
        $page->callMountedAction();
        $this->assertStringContainsString('Badges: +Theirs', $this->notification()[1]);
        $this->assertSame(['Old, changed', 'Theirs'], array_column(array_values($page->get('mountedActions.0.data.badges')), 'label'));
        Screens::save($page);
        $this->assertSame(['Old, changed', 'Theirs'], $labels());

        // Something typed and erased again is not a change of mine, so theirs appears.
        $page = Screens::edit(Screens::open(LinkResource::class), $link);
        $page->set('mountedActions.0.data.badges.'.array_key_first($page->get('mountedActions.0.data.badges')).'.hint', '');
        $this->byOther(fn () => $old->fresh()->update(['label' => 'Old, changed again']));
        $page->callMountedAction();
        $this->assertStringNotContainsString('yours will be kept', $this->notification()[1]);
        Screens::save($page);
        $this->assertSame(['Old, changed again', 'Theirs'], $labels());
        $old->fresh()->update(['label' => 'Old, changed']);

        // Both add one at the same time.
        $page = Screens::edit(Screens::open(LinkResource::class), $link);
        $page->set('mountedActions.0.data.badges', $page->get('mountedActions.0.data.badges') + ['mine' => $new]);
        $this->byOther(fn () => Make::badge($link, [], ['label' => 'Theirs too']));
        $page->callMountedAction();
        $this->assertStringContainsString('yours will be kept: Badges', $this->notification()[1]);
        Screens::save($page);
        $this->assertEqualsCanonicalizing(['Old, changed', 'Theirs', 'Theirs too', 'Mine'], $labels());

        // They delete one while I change it: I am told, and it comes back with my change.
        $page = Screens::edit(Screens::open(LinkResource::class), $link);
        $key = array_key_first($page->get('mountedActions.0.data.badges'));
        $page->set("mountedActions.0.data.badges.{$key}.label", 'Still needed');
        $this->byOther(fn () => $old->fresh()->delete());
        $page->callMountedAction();
        $this->assertSame(self::TITLE, $this->notification()[0]);
        Screens::save($page);
        $this->assertSame('Still needed', $old->fresh()->label);
        $this->assertNotSoftDeleted($old);

        // Where a badge can be seen belongs to the badge.
        $page = Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['name' => 'Again']);
        $this->byOther(fn () => $old->fresh()->units()->attach($unit));
        $page->callMountedAction();
        $this->assertSame(self::TITLE, $this->notification()[0]);
    }

    /**
     * The own address of one unit takes nothing away from the other, so nobody has to be stopped.
     */
    public function test_editors_of_two_units_do_not_disturb_each_other_on_a_common_link(): void
    {
        [$one, $two] = [Make::unit('one'), Make::unit('two')];
        $link = Make::link();
        [$me, $colleague, $sameUnit, $admin] = [Make::editor($one), Make::editor($two), Make::editor($one), Make::admin()];
        $this->actingAs($me);
        $page = Screens::edit(Screens::open(LinkResource::class), $link, 'own')->fillForm(["own.{$one->id}.note" => 'Mine']);

        $this->byOther(fn () => $link->units()->attach($two, ['note' => 'Theirs']), $colleague);

        Screens::save($page);
        $this->assertSame(['Mine', 'Theirs'], [$link->fresh()->noteFor($one), $link->fresh()->noteFor($two)]);

        // An address given by an admin does not either, because it is not on this form.
        $page = Screens::edit(Screens::open(LinkResource::class), $link, 'own')->fillForm(["own.{$one->id}.note" => 'Mine too']);
        $this->byOther(fn () => $link->units()->updateExistingPivot($one->id, ['url' => 'https://one.example.com']), $admin);
        Screens::save($page);
        $this->assertSame(['Mine too', 'https://one.example.com'], [$link->fresh()->noteFor($one), $link->fresh()->urlFor($one)]);

        // Two people of the same unit do.
        $page = Screens::edit(Screens::open(LinkResource::class), $link, 'own')->fillForm(["own.{$one->id}.note" => 'Mine again']);
        $this->byOther(fn () => $link->units()->updateExistingPivot($one->id, ['note' => 'Changed']), $sameUnit);
        $page->callMountedAction();
        [$title, $body] = $this->notification();
        $this->assertSame(self::TITLE, $title);
        $this->assertStringContainsString('Another user', $body);
        Screens::save($page);
        $this->assertSame('Mine again', $link->fresh()->noteFor($one));
    }

    public function test_new_order_does_not_stop_an_edit_and_the_edit_keeps_the_order(): void
    {
        [$a, $b] = [Make::category('A'), Make::category('B')];
        $this->actingAs($this->me);
        $page = Screens::edit(Screens::open(CategoryResource::class), $a)->fillForm(['title' => 'A, changed']);

        $this->byOther(fn () => Category::reorder([$b->id, $a->id]));

        Screens::save($page);
        $this->assertSame(['B', 'A, changed'], Category::orderBy('sort_order')->pluck('title')->all());
    }

    public function test_two_people_ordering_the_same_list(): void
    {
        [$a, $b, $c] = [Make::category('A'), Make::category('B'), Make::category('C')];
        $order = fn (): array => Category::orderBy('sort_order')->pluck('title')->all();
        $this->actingAs($this->me);

        foreach ([
            'another order' => fn () => Category::reorder([$c->id, $a->id, $b->id]),
            'a new one' => fn () => Make::category('D'),
            'one less' => fn () => $b->delete(),
            'one in another column' => fn () => $a->fresh()->update(['column' => 2]),
        ] as $case => $change) {
            $page = Screens::open(CategoryResource::class)->call('toggleTableReordering');
            $this->byOther($change);
            $theirs = $order();

            $page->call('reorderTable', [(string) $c->id, (string) $b->id, (string) $a->id]);
            $this->assertStringContainsString('so the new order is not saved', (string) $this->notification()[0], $case);
            $this->assertSame($theirs, $order(), $case);
        }

        // Now the present order is on the page, and the second try goes through. Renaming is not in the way.
        $this->byOther(fn () => $c->fresh()->update(['title' => 'C, renamed']));
        $rest = Category::where('column', 1)->orderByDesc('sort_order')->get()->all();
        Screens::drag($page, $rest);
        $this->assertSame(array_map(fn (Category $category): string => $category->title, $rest), Category::where('column', 1)->orderBy('sort_order')->pluck('title')->all());
    }

    private function byOther(callable $change, ?User $other = null): void
    {
        $me = auth()->user();
        auth()->forgetUser();
        $this->actingAs($other ?? $this->other);
        $change();
        auth()->forgetUser();
        $this->actingAs($me);
    }
}
