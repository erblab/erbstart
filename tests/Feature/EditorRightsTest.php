<?php

namespace Tests\Feature;

use App\Models\Assignments\LinkUnit;
use App\Models\Badge;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Make;
use Tests\TestCase;

/**
 * Who may write what. These calls go straight to the models, so they do not depend on what the screens show.
 */
class EditorRightsTest extends TestCase
{
    use RefreshDatabase;

    private Unit $own;

    private Unit $other;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->own = Make::unit('own');
        $this->other = Make::unit('other');
        $this->editor = Make::editor($this->own);
    }

    public function test_editor_manages_the_content_of_the_own_unit(): void
    {
        $category = Make::category();
        $this->actingAs($this->editor);

        foreach ([
            [Link::class, ['category_id' => $category->id, 'name' => 'New'], ['name' => 'Changed']],
            [QuickLink::class, ['label' => 'New', 'url' => 'https://example.com'], ['label' => 'Changed']],
            [FooterLink::class, ['label' => 'New', 'url' => 'https://example.com'], ['label' => 'Changed']],
            [Message::class, ['title' => 'New'], ['title' => 'Changed']],
        ] as [$class, $data, $change]) {
            $item = $class::create($data);
            $item->units()->attach($this->own);
            $item->fresh()->update($change);
            $this->assertDatabaseHas($item->getTable(), ['id' => $item->id, ...$change]);

            $item->fresh()->delete();
            $this->assertSoftDeleted($item);
            $class::onlyTrashed()->find($item->id)->restore();
            $this->assertNotSoftDeleted($item);
        }

        $badge = Badge::create(['link_id' => Link::first()->id, 'label' => 'New']);
        $badge->units()->attach($this->own);
        $badge->fresh()->update(['label' => 'Changed']);
        $this->assertSame('Changed', $badge->fresh()->label);
    }

    public function test_editor_may_put_a_link_into_any_category(): void
    {
        [$one, $two] = [Make::category('One'), Make::category('Two')];
        $link = Make::link([$this->own], ['category_id' => $one->id]);
        $this->actingAs($this->editor);

        $link->update(['category_id' => $two->id]);

        $this->assertSame($two->id, $link->fresh()->category_id);
    }

    public function test_editor_cannot_touch_shared_content_or_that_of_another_unit(): void
    {
        $cases = ['shared' => Make::contents(), 'other unit' => Make::contents([$this->other]), 'both units' => Make::contents([$this->own, $this->other])];
        $before = $this->contents();
        $this->actingAs($this->editor);

        foreach ($cases as $case => $items) {
            foreach ($items as $class => $item) {
                $field = $item instanceof Message ? 'title' : ($item instanceof Link ? 'name' : 'label');

                $this->assertForbiddenToUser(fn () => $item->fresh()->update([$field => 'Hijacked']), "update {$case} {$class}");
                $this->assertForbiddenToUser(fn () => $item->fresh()->update(['is_shared' => ! $item->is_shared]), "sharing {$case} {$class}");
                $this->assertForbiddenToUser(fn () => $item->fresh()->delete(), "delete {$case} {$class}");
                $this->assertForbiddenToUser(fn () => $item->fresh()->forceDelete(), "permanent delete {$case} {$class}");

                // On a shared link this row is only the unit's own address and note, which is allowed; see below.
                if ($case !== 'shared' || ! $item instanceof Link) {
                    $this->assertForbiddenToUser(fn () => $item->fresh()->units()->sync([$this->own->id]), "taking over {$case} {$class}");
                    $case === 'both units' || $this->assertForbiddenToUser(fn () => $item->fresh()->units()->attach($this->own), "adding the own unit to {$case} {$class}");
                }
            }
        }

        $this->assertEquals($before, $this->contents());
    }

    public function test_editor_cannot_restore_the_deleted_content_of_others(): void
    {
        $shared = Make::link();
        $foreign = Make::link([$this->other]);
        $shared->delete();
        $foreign->delete();
        $this->actingAs($this->editor);

        $this->assertForbiddenToUser(fn () => $shared->fresh()->restore());
        $this->assertForbiddenToUser(fn () => $foreign->fresh()->restore());
    }

    public function test_editor_cannot_make_content_appear_in_another_unit(): void
    {
        $category = Make::category();
        $mine = Make::link([$this->own]);
        $this->actingAs($this->editor);

        $this->assertForbiddenToUser(fn () => Link::create(['category_id' => $category->id, 'name' => 'x', 'is_shared' => true]));
        $this->assertForbiddenToUser(fn () => $mine->update(['is_shared' => true]));
        $this->assertForbiddenToUser(fn () => $mine->fresh()->units()->attach($this->other));
        $this->assertForbiddenToUser(fn () => LinkUnit::create(['link_id' => $mine->id, 'unit_id' => $this->other->id]));
        $this->assertForbiddenToUser(fn () => $mine->assignments()->first()->update(['unit_id' => $this->other->id]));

        $new = Link::create(['category_id' => $category->id, 'name' => 'x']);
        $this->assertForbiddenToUser(fn () => $new->units()->attach($this->other));
        $this->assertSame([$this->own->id], $mine->fresh()->assignments->pluck('unit_id')->all());
    }

    public function test_stale_copy_does_not_get_around_the_rule(): void
    {
        $link = Make::link([$this->own]);
        $stale = Link::find($link->id);
        $link->update(['is_shared' => true]);
        $this->actingAs($this->editor);

        $this->assertForbiddenToUser(fn () => $stale->update(['name' => 'Hijacked']));
    }

    public function test_editor_gives_the_own_unit_a_different_note_on_a_common_link(): void
    {
        $shared = Make::link([], ['note' => 'Common']);
        $both = Make::link([$this->own, $this->other], ['note' => 'Common']);
        $this->actingAs($this->editor);

        $shared->units()->attach($this->own, ['note' => 'Ours']);
        $shared->units()->updateExistingPivot($this->own->id, ['note' => 'Ours, changed']);
        $both->units()->updateExistingPivot($this->own->id, ['note' => 'Ours']);

        $this->assertSame(['Ours, changed', 'Common'], [$shared->fresh()->noteFor($this->own), $shared->fresh()->noteFor($this->other)]);
        $this->assertSame(['Ours', 'Common'], [$both->fresh()->noteFor($this->own), $both->fresh()->noteFor($this->other)]);

        // Withdrawing it is fine too, the link stays visible.
        $shared->fresh()->units()->detach($this->own);
        $this->assertTrue(Link::visibleIn($this->own)->whereKey($shared->id)->exists());
    }

    /**
     * A wrong address would lead every computer of the unit to the wrong place.
     */
    public function test_address_of_a_common_link_is_up_to_the_admin_in_the_own_unit_too(): void
    {
        [$new, $shared, $both] = [Make::link(), Make::link(), Make::link([$this->own, $this->other])];
        $shared->units()->attach($this->own, ['url' => 'https://own.example.com', 'note' => 'Ours']);
        $mine = Make::link([$this->own]);
        $this->actingAs($this->editor);
        $evil = ['url' => 'https://evil.example.com'];

        $this->assertForbiddenToUser(fn () => $new->units()->attach($this->own, $evil));
        $this->assertForbiddenToUser(fn () => $shared->units()->updateExistingPivot($this->own->id, $evil));
        $this->assertForbiddenToUser(fn () => $shared->units()->updateExistingPivot($this->own->id, ['url' => null]));
        $this->assertForbiddenToUser(fn () => $shared->units()->detach($this->own), 'It would take the address away.');
        $this->assertForbiddenToUser(fn () => $both->units()->updateExistingPivot($this->own->id, $evil));
        $this->assertSame('https://own.example.com', $shared->fresh()->urlFor($this->own));

        // On a link that only the own units see, the editor decides.
        $mine->units()->updateExistingPivot($this->own->id, ['url' => 'https://mine.example.com']);
        $this->assertSame('https://mine.example.com', $mine->fresh()->urlFor($this->own));
    }

    public function test_editor_cannot_change_the_address_of_another_unit_nor_hide_a_common_link(): void
    {
        $shared = Make::link();
        $shared->units()->attach($this->other, ['url' => 'https://other.example.com']);
        $both = Make::link([$this->own, $this->other]);
        $this->actingAs($this->editor);

        $this->assertForbiddenToUser(fn () => $shared->units()->updateExistingPivot($this->other->id, ['url' => 'https://evil.example.com']));
        $this->assertForbiddenToUser(fn () => $shared->units()->detach($this->other));

        // Neither can the row of the other unit be taken over, nor the own row moved to another link.
        $this->assertForbiddenToUser(fn () => $shared->assignments()->firstWhere('unit_id', $this->other->id)->update(['unit_id' => $this->own->id]));
        $this->assertForbiddenToUser(fn () => $both->assignments()->firstWhere('unit_id', $this->own->id)->update(['link_id' => $shared->id]));
        $this->assertForbiddenToUser(fn () => $both->units()->updateExistingPivot($this->other->id, ['note' => 'x']));
        $this->assertForbiddenToUser(fn () => $both->units()->detach($this->own));
        $this->assertSame('https://other.example.com', $shared->fresh()->urlFor($this->other));
    }

    public function test_badge_of_a_common_link_is_up_to_the_admin(): void
    {
        $shared = Make::link();
        $badge = Make::badge($shared, [$this->own]);
        $mine = Make::link([$this->own]);
        $myBadge = Make::badge($mine, [$this->own]);
        $this->actingAs($this->editor);

        $this->assertForbiddenToUser(fn () => Badge::create(['link_id' => $shared->id, 'label' => 'x']));
        $this->assertForbiddenToUser(fn () => $badge->update(['label' => 'x']));
        $this->assertForbiddenToUser(fn () => $badge->fresh()->delete());
        $this->assertForbiddenToUser(fn () => $myBadge->update(['link_id' => $shared->id]));
    }

    public function test_editor_manages_every_badge_of_the_own_link(): void
    {
        $mine = Make::link([$this->own]);
        // Visible wherever its link is, and that is only the own unit.
        $badge = Make::badge($mine);
        $this->actingAs($this->editor);

        $badge->update(['label' => 'Changed']);
        $new = Badge::create(['link_id' => $mine->id, 'label' => 'New', 'is_shared' => true]);
        Badge::reorder([$new->id, $badge->id]);
        $this->assertSame(['New', 'Changed'], $mine->badges()->orderBy('sort_order')->pluck('label')->all());

        // From everywhere to the own unit only, and back.
        $badge->fresh()->update(['is_shared' => false]);
        $badge->fresh()->units()->attach($this->own);
        $this->assertForbiddenToUser(fn () => $badge->fresh()->units()->attach($this->other));
        $badge->fresh()->units()->detach($this->own);
        $badge->fresh()->update(['is_shared' => true]);
        $badge->fresh()->delete();
        $this->assertSoftDeleted($badge);

        // Once the link is common, so are its badges.
        auth()->forgetUser();
        $mine->update(['is_shared' => true]);
        $this->actingAs($this->editor);
        $this->assertForbiddenToUser(fn () => $new->fresh()->update(['label' => 'x']));
        $this->assertForbiddenToUser(fn () => $new->fresh()->delete());
        $this->assertForbiddenToUser(fn () => $badge->fresh()->restore());
    }

    public function test_editor_puts_only_the_own_content_in_order(): void
    {
        $category = Make::category();
        $link = fn (array $units, string $name): Link => Make::link($units, ['category_id' => $category->id, 'name' => $name]);
        [$one, $shared, $two, $foreign] = [$link([$this->own], 'One'), $link([], 'Shared'), $link([$this->own], 'Two'), $link([$this->other], 'Foreign')];
        [$later, $nobody] = [Make::category('Later'), Make::editor()];
        $this->actingAs($this->editor);

        Link::reorder([$two->id, $one->id]);
        $this->assertSame(['Two', 'Shared', 'One', 'Foreign'], Link::orderBy('sort_order')->pluck('name')->all());

        foreach ([[$shared->id, $two->id], [$foreign->id, $one->id]] as $order) {
            $this->assertForbiddenToUser(fn () => Link::reorder($order));
        }
        $this->assertForbiddenToUser(fn () => Category::reorder([$later->id, $category->id]));
        $this->assertSame(['Two', 'Shared', 'One', 'Foreign'], Link::orderBy('sort_order')->pluck('name')->all());

        $this->assertTrue(Gate::allows('reorder', Link::class));
        $this->assertFalse(Gate::allows('reorder', Category::class));
        $this->assertFalse(Gate::forUser($nobody)->allows('reorder', Link::class));
    }

    public function test_only_the_admin_manages_categories_units_look_and_users(): void
    {
        $category = Make::category();
        $network = $this->own->networks()->create(['cidr' => '192.0.2.0/24']);
        $someone = Make::editor();
        $this->actingAs($this->editor);

        foreach ([
            fn () => Category::create(['title' => 'x']),
            fn () => $category->update(['title' => 'x']),
            fn () => $category->fresh()->delete(),
            fn () => Unit::create(['name' => 'x', 'slug' => 'x']),
            fn () => $this->own->update(['name' => 'x']),
            fn () => $this->own->fresh()->delete(),
            fn () => $this->own->networks()->create(['cidr' => '198.51.100.0/24']),
            fn () => $network->update(['cidr' => '198.51.100.0/24']),
            fn () => $network->fresh()->delete(),
            fn () => Setting::current()->update(['title' => 'x']),
            fn () => User::create(['name' => 'x', 'username' => 'x', 'password' => 'invented words for testing']),
            fn () => $someone->update(['name' => 'x']),
            fn () => $someone->fresh()->delete(),
            fn () => $this->editor->units()->attach($this->other),
            fn () => User::find($this->editor->id)->update(['role' => 'admin']),
            fn () => User::find($this->editor->id)->update(['password' => 'other invented words', 'role' => 'admin']),
        ] as $number => $action) {
            $this->assertForbiddenToUser($action, "action {$number}");
        }

        foreach ([User::class, Setting::class] as $class) {
            $this->assertFalse(Gate::allows('viewAny', $class), $class);
        }
    }

    public function test_withdrawn_unit_and_role_count_at_once(): void
    {
        $link = Make::link([$this->own]);
        $this->actingAs($this->editor);
        $link->update(['name' => 'Still mine']);

        DB::table('user_unit')->where('user_id', $this->editor->id)->delete();

        $this->assertForbiddenToUser(fn () => $link->update(['name' => 'Not any more']));
    }

    public function test_switched_off_user_may_do_nothing(): void
    {
        $link = Make::link([$this->own]);
        $admin = Make::admin();
        Make::admin();
        $admin->update(['is_active' => false]);
        $this->editor->update(['is_active' => false]);

        foreach ([$admin, $this->editor] as $user) {
            $this->actingAs($user->fresh());
            $this->assertForbiddenToUser(fn () => $link->fresh()->update(['name' => 'x']));
            $this->assertFalse(Gate::allows('viewAny', Link::class));
        }
    }

    public function test_admin_may_do_everything(): void
    {
        $contents = [...array_values(Make::contents()), ...array_values(Make::contents([$this->other]))];
        $this->actingAs(Make::admin());

        foreach ($contents as $item) {
            $item->units()->sync([$this->own->id, $this->other->id]);
            $item->update(['is_shared' => false]);
            $item->delete();
            $item->restore();
            $item->forceDelete();
            $this->assertModelMissing($item);
        }

        $category = Category::create(['title' => 'New']);
        $category->update(['title' => 'Changed']);
        $category->delete();
        $unit = Unit::create(['name' => 'New', 'slug' => 'new']);
        $unit->networks()->create(['cidr' => '192.0.2.0/24']);
        $unit->delete();
        Setting::current()->update(['title' => 'Changed']);
        $this->assertSame('Changed', Setting::current()->title);
    }

    public function test_every_model_has_a_policy(): void
    {
        foreach ([...glob(app_path('Models/*.php')), ...glob(app_path('Models/Assignments/*.php'))] as $file) {
            $class = 'App\\Models\\'.str_replace('/', '\\', substr($file, strlen(app_path('Models/')), -4));

            if (is_subclass_of($class, Model::class) && ! (new \ReflectionClass($class))->isAbstract()) {
                $this->assertNotNull(Gate::getPolicyFor($class), $class);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function contents(): array
    {
        return collect(['links', 'quick_links', 'footer_links', 'messages', 'link_unit', 'quick_link_unit', 'footer_link_unit', 'message_unit'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()])->all();
    }
}
