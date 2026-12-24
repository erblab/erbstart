<?php

namespace Tests\Feature;

use App\Filament\Resources\FooterLinks\Pages\ManageFooterLinks;
use App\Filament\Resources\Links\LinkResource;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\Setting;
use App\StartPage\PageStore;
use App\Support\Languages;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Filament\Livewire\Topbar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Support\Make;
use Tests\Support\Screens;
use Tests\TestCase;

/**
 * The language of the screens is the user's own, that of the start page belongs to the installation. A new language is a
 * new file and nothing else.
 */
class OwnLanguageTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        // Only the two languages these tests rely on, in a folder of their own: a trial language never gets among the
        // real ones, and a real translation added later does not change what is tested here.
        $this->folder = "{$this->pages}-lang";
        File::ensureDirectoryExists($this->folder);
        foreach (['en', 'hu'] as $language) {
            File::copy(lang_path("{$language}.json"), "{$this->folder}/{$language}.json");
        }
        $this->app->useLangPath($this->folder);
        // Made again with the new folder, otherwise the texts would still come from the real one.
        $this->app->forgetInstance('translation.loader');
        $this->app->forgetInstance('translator');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_each_user_has_an_own_language_and_the_login_has_that_of_the_installation(): void
    {
        [$first, $second] = [Make::admin(['locale' => 'hu']), Make::admin()];

        $this->get('/admin/login')->assertSee('lang="en"', escape: false);
        $this->actingAs($first)->get('/admin/users')->assertSee('lang="hu"', escape: false)->assertSee('Felhasználók');
        app()->setLocale('en');
        $this->actingAs($second)->get('/admin/users')->assertSee('lang="en"', escape: false)->assertSee('Users');
    }

    public function test_language_can_be_chosen_in_the_menu_of_the_user_also_by_an_editor(): void
    {
        [$user, $other] = [Make::editor(Make::unit('one')), Make::editor(Make::unit('two'))];
        $this->actingAs($user);
        Filament::setCurrentPanel('admin');

        Livewire::test(Topbar::class)->call('mountAction', 'language')->set('mountedActions.0.data.locale', 'hu')->call('callMountedAction')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('hu', $user->fresh()->locale);

        Livewire::test(Topbar::class)->call('mountAction', 'language')->set('mountedActions.0.data.locale', null)->call('callMountedAction')->assertHasNoErrors()->assertRedirect();
        $this->assertNull($user->fresh()->locale);

        $this->assertRefused(fn () => $user->fresh()->update(['locale' => 'xx']));
        $this->assertForbiddenToUser(fn () => $user->fresh()->update(['locale' => 'hu', 'name' => 'Other']), 'Only the language, nothing else along with it.');
        $this->assertForbiddenToUser(fn () => $other->update(['locale' => 'hu']));
    }

    /**
     * The framework keeps the language of the user in the same place as that of the installation.
     */
    public function test_buttons_for_something_new_are_written_as_hungarian_does_it(): void
    {
        $this->actingAs(Make::admin(['locale' => 'hu']));

        foreach (['links' => 'Új link', 'categories' => 'Új kategória', 'quick-links' => 'Új gyors elérés', 'messages' => 'Új üzenet', 'footer-links' => 'Új láblécelem', 'units' => 'Új részleg', 'users' => 'Új felhasználó'] as $list => $button) {
            $page = HTMLDocument::createFromString((string) $this->get("/admin/{$list}")->assertOk()->getContent(), LIBXML_NOERROR);
            $this->assertSame($button, trim($page->querySelector('.fi-header-actions-ctn button, .fi-header button')->textContent));
        }

        foreach ([ManageUsers::class => 'Új felhasználó', ManageFooterLinks::class => 'Új láblécelem'] as $list => $heading) {
            app()->setLocale('hu');
            $this->assertSame($heading, Livewire::test($list)->mountAction('create')->instance()->getMountedAction()->getModalHeading());
        }
    }

    public function test_saving_in_another_language_leaves_the_start_page_in_that_of_the_installation(): void
    {
        Make::unit('one');
        $this->assertStringContainsString('lang="en"', $this->html());

        $this->actingAs(Make::admin(['locale' => 'hu']))->get('/admin/links')->assertSee('Linkek');
        Screens::create(LinkResource::class, ['name' => 'New one', 'category_id' => Make::category()->id]);
        $this->assertStringContainsString('New one', $this->html());
        $this->assertStringContainsString('lang="en"', $this->html());

        Setting::current()->update(['locale' => 'hu']);
        app()->setLocale('en');
        $this->assertStringContainsString('lang="hu"', $this->html());
    }

    public function test_new_language_is_a_single_file(): void
    {
        $this->assertSame(['en', 'hu'], Languages::available());
        $this->assertSame(['en' => 'English', 'hu' => 'Magyar'], Languages::names());

        // Half finished on purpose: what is missing appears in English.
        File::put("{$this->folder}/de.json", json_encode(['Links' => 'Verweise', 'Search… (Ctrl+K)' => 'Suchen… (Strg+K)']));
        $this->assertSame(['de' => 'Deutsch', 'en' => 'English', 'hu' => 'Magyar'], Languages::names());

        Make::unit('one');
        Setting::current()->update(['locale' => 'de']);
        $this->assertStringContainsString('lang="de"', $this->html());
        $this->assertStringContainsString('Suchen… (Strg+K)', $this->html());
        $this->assertStringContainsString('Login', $this->html());

        $this->actingAs(Make::admin(['locale' => 'de']))->get('/admin/links')->assertOk()->assertSee('Verweise')->assertSee('Quick links');
        $this->get('/admin/look')->assertOk()->assertSee('Deutsch')->assertSee('Magyar');
    }

    public function test_spoiled_or_odd_language_file_is_left_out_and_stops_nothing(): void
    {
        File::put("{$this->folder}/de.json", '{"Links": "Verweise",}');
        File::put("{$this->folder}/en copy.json", '{}');
        File::put("{$this->folder}/pt_BR.json", '{"Links": "Atalhos"}');
        $this->assertSame(['en', 'hu', 'pt_BR'], Languages::available());

        $this->assertRefused(fn () => Setting::current()->update(['locale' => 'de']));
        Make::unit('one');
        Setting::current()->update(['locale' => 'pt_BR']);
        File::put("{$this->folder}/pt_BR.json", '{');
        Setting::current()->update(['title' => 'Goes on']);
        $this->assertStringContainsString('Goes on', $this->html());
        $this->assertStringContainsString('lang="en"', $this->html());

        config(['erbstart.locale' => 'pt_BR']);
        $this->assertSame('en', Languages::ofInstallation());
        $admin = Make::admin(['locale' => 'hu']);
        File::put("{$this->folder}/hu.json", '{');
        $this->actingAs($admin)->get('/admin/links')->assertOk()->assertSee('lang="en"', escape: false);
    }

    private function html(): string
    {
        $store = app(PageStore::class);

        return (string) $store->page($store->current()['release'], 'one');
    }
}
