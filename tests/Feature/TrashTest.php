<?php

namespace Tests\Feature;

use App\Filament\Pages\Trash;
use App\Models\Record;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\Make;
use Tests\TestCase;

class TrashTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_kind_of_record_with_a_trash_is_on_the_page(): void
    {
        $classes = collect(glob(app_path('Models/*.php')))->map(fn (string $file): string => 'App\\Models\\'.basename($file, '.php'))
            ->filter(fn (string $class): bool => $class === User::class || (is_subclass_of($class, Record::class) && ! (new \ReflectionClass($class))->isAbstract()));

        $this->assertEqualsCanonicalizing($classes->values()->all(), Trash::MODELS);
    }

    public function test_admin_sees_who_deleted_it_restores_and_deletes_for_good(): void
    {
        $admin = Make::admin(['name' => 'Sample Admin']);
        [$one, $two] = [Make::link([], ['name' => 'First link']), Make::link([], ['name' => 'Second link'])];
        $this->actingAs($admin);
        $this->freezeSecond();
        $one->delete();
        $this->travel(1)->seconds();
        $two->delete();

        // The latest is at the top.
        $this->get('/admin/trash')->assertOk()->assertSeeInOrder(['Second link', 'First link'])->assertSee('Sample Admin');

        Livewire::test(Trash::class)
            ->callAction(TestAction::make('restore')->table("links:{$one->id}"))
            ->callAction(TestAction::make('forceDelete')->table("links:{$two->id}"));

        $this->assertNotSoftDeleted($one);
        $this->assertModelMissing($two);
    }

    public function test_editor_sees_and_restores_only_the_own_content(): void
    {
        [$own, $other] = [Make::unit('own'), Make::unit('other')];
        $items = ['Mine' => Make::link([$own], ['name' => 'Mine']), 'Foreign' => Make::link([$other], ['name' => 'Foreign']), 'Shared' => Make::link([], ['name' => 'Shared one'])];
        $user = Make::editor();
        $editor = Make::editor($own);
        $this->actingAs(Make::admin(['name' => 'Sample Admin']));
        $user->delete();
        collect($items)->each->delete();
        auth()->forgetUser();

        $this->actingAs($editor)->get('/admin/trash')->assertOk()->assertSee('Mine')
            ->assertDontSee('Foreign')->assertDontSee('Shared one')->assertDontSee('Sample Admin')->assertDontSee($user->username);

        $page = Livewire::test(Trash::class);
        $page->callAction(TestAction::make('restore')->table("links:{$items['Mine']->id}"));
        $this->assertNotSoftDeleted($items['Mine']);

        // Bypassing the list does not help.
        foreach (["links:{$items['Foreign']->id}", "users:{$user->id}"] as $key) {
            foreach (['restore', 'forceDelete'] as $action) {
                rescue(fn () => Livewire::test(Trash::class)->call('mountTableAction', $action, $key)->call('callMountedAction'), report: false);
            }
        }
        $this->assertSoftDeleted($items['Foreign']);
        $this->assertSoftDeleted($user);
    }

    public function test_nothing_else_can_be_reached_through_a_forged_key(): void
    {
        $this->actingAs(Make::admin());

        foreach (['settings:1', 'audit_logs:1', 'links:999', 'links', ''] as $key) {
            rescue(fn () => Livewire::test(Trash::class)->call('mountTableAction', 'forceDelete', $key)->call('callMountedAction'), report: false);
        }

        $this->assertDatabaseCount('settings', 1);
    }
}
