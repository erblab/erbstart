<?php

namespace Tests\Feature;

use App\Enums\ColorScheme;
use App\Enums\Font;
use App\Enums\Preset;
use App\Filament\Resources\Look\LookResource;
use App\Filament\Resources\Look\Pages\EditLook;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Unit;
use App\Rules\Picture;
use App\StartPage\PageStore;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\GenerateSignedUploadUrl;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Make;
use Tests\Support\Pictures;
use Tests\Support\Screens;
use Tests\TestCase;

/**
 * The menu item "Look".
 */
class LookTest extends TestCase
{
    use RefreshDatabase;

    private const VALUES = [
        'title' => 'Garden links', 'logo_text' => 'Garden company', 'logo_subtext' => 'Flowers', 'primary_color' => '#7a1f5c', 'header_color' => '#114422', 'accent_color' => '#c08a00', 'page_color' => '#e8f0e0',
        'header_gradient' => true, 'font' => 'inter', 'columns' => 4, 'locale' => 'hu', 'color_scheme' => ColorScheme::Dark,
        'chooser_enabled' => 0, 'own_network_only' => true, 'chooser_title' => 'Where do you work?', 'chooser_text' => 'Choose one', 'no_unit_title' => 'Unknown computer', 'no_unit_text' => 'Call us',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_every_field_comes_back_after_saving_and_is_on_the_page(): void
    {
        Make::unit('one');
        $this->actingAs(Make::admin());

        $this->page()->fillForm(self::VALUES + ['logo_file' => $this->file(Pictures::png())])->call('save')->assertHasNoFormErrors()
            ->assertSchemaStateSet(['logo_file' => []])->assertSchemaStateSet(self::VALUES);

        $this->page()->assertSchemaStateSet(self::VALUES)->assertSee('PNG, 4 × 2');
        $this->assertSame(Picture::address(Pictures::png()), Setting::current()->logo);
        $html = $this->html('one');
        foreach (['Garden links', 'Garden company', 'Flowers', '--main:#7a1f5c', '--head:#114422', '--accent:#c08a00', 'data-font="inter"', '--columns:4', 'lang="hu"', Picture::address(Pictures::png())] as $part) {
            $this->assertStringContainsString($part, $html);
        }
        $this->assertSame([], array_filter(Storage::disk('tmp-for-tests')->allFiles(), fn (string $file): bool => ! str_ends_with($file, '.json')), 'The uploaded file is not left there.');

        // An emptied colour is the one of the program again, and without the logo there is the word mark.
        $this->page()->fillForm(['primary_color' => '', 'header_color' => null, 'accent_color' => '', 'page_color' => '', 'color_scheme' => 'light'])->set('data.logo', null)->call('save')->assertHasNoFormErrors();
        $this->assertSame([null, null, null, null, null], array_values(Setting::current()->only(['primary_color', 'header_color', 'accent_color', 'page_color', 'logo'])));
        $this->assertStringContainsString('--main:#0e7490', $this->html('one'));
        $this->assertStringNotContainsString('<img', explode('<footer', $this->html('one'))[0]);
    }

    public function test_saving_without_a_change_writes_nothing(): void
    {
        Setting::current()->update(['logo' => Picture::address(Pictures::png())] + self::VALUES);
        $this->actingAs(Make::admin());
        $before = Screens::everything();

        $this->page()->call('save')->assertHasNoFormErrors();

        $this->assertSame($before, Screens::everything());
    }

    public function test_preview_is_the_page_that_saving_publishes_and_changes_nothing_until_then(): void
    {
        Make::unit('one');
        $two = Make::unit('two');
        Make::link();
        $this->actingAs(Make::admin());
        $before = Screens::everything();

        $page = $this->page()->fillForm(self::VALUES + ['logo_file' => $this->file(Pictures::webp()), 'preview_unit' => $two->id]);
        $html = $this->preview($page)['html'];
        $this->assertSame($before, Screens::everything());

        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame($this->html('two'), $html);
        $this->assertStringContainsString('Unit two', $this->preview($page)['html'], 'It stays at the chosen unit.');
    }

    /**
     * An unknown network gets a page of its own, so that one has to be seen as well, and at once when it is being edited.
     */
    public function test_preview_shows_what_an_unknown_network_gets(): void
    {
        Make::unit('one');
        Make::unit('two');
        $this->actingAs(Make::admin());
        $before = Screens::everything();

        $page = $this->page();
        $this->assertStringContainsString('Unit one', $this->preview($page)['html']);
        $this->assertSame($this->html('_choose'), $this->preview($page->set('data.preview_unit', 'unknown'))['html']);

        $page = $this->page()->set('data.chooser_title', 'Where do you work?');
        $this->assertStringContainsString('<h2>Where do you work?</h2>', $this->preview($page)['html'], 'The one being edited is shown.');

        $html = $this->preview($page->set('data.chooser_enabled', '0'))['html'];
        $this->assertStringContainsString('<h2>There is no start page for this network.</h2>', $html);
        $this->assertStringNotContainsString('class="chooser"', $html);
        $html = $this->preview($page->set('data.no_unit_title', '<b>Who</b> are you?'))['html'];
        $this->assertStringContainsString('<h2>&lt;b&gt;Who&lt;/b&gt; are you?</h2>', $html);
        $this->assertSame($before, Screens::everything());

        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame($this->html('_no-unit'), $html);
        $this->assertSame($html, $this->preview($page)['html'], 'It stays there after saving.');
        $this->assertSame('Where do you work?', Setting::current()->chooser_title, 'What was typed before switching it off is not lost.');

        // The units can be looked at as before.
        $this->assertStringContainsString('Unit two', $this->preview($page->set('data.preview_unit', (string) Unit::query()->latest('id')->value('id')))['html']);
    }

    public function test_units_without_a_network_are_named_if_choosing_is_switched_off(): void
    {
        $this->actingAs(Make::admin());
        [$one, $two] = [Make::unit('one', '192.0.2.0/24'), Make::unit('two')];
        Make::unit('three');
        Make::unit('thrown-away')->delete();
        $two->update(['name' => '<b>Two</b>']);
        $callouts = fn (Testable $page): array => array_map(fn ($callout): string => $callout->textContent, iterator_to_array(HTMLDocument::createFromString($this->shown($page), LIBXML_NOERROR)->querySelectorAll('.fi-callout')));

        $this->assertSame([], $callouts($page = $this->page()));
        $this->assertCount(1, $told = $callouts($page->set('data.chooser_enabled', '0')));
        $this->assertStringContainsString('<b>Two</b>, Unit three', $told[0]);
        $this->assertStringNotContainsString('Unit one', $told[0]);
        $this->assertStringNotContainsString('away', $told[0]);
        $this->assertStringContainsString('Nobody can open', $callouts($page->set('data.own_network_only', true))[0]);
        $this->assertSame([], $callouts($page->set('data.chooser_enabled', '1')));

        $one->networks()->first()->delete();
        $this->assertCount(1, $told = $callouts($this->page()->set('data.chooser_enabled', '0')));
        $this->assertStringContainsString('No unit has a network', $told[0]);
        $this->assertStringContainsString('No page opens from anywhere', $callouts($this->page()->set('data.chooser_enabled', '0')->set('data.own_network_only', true))[0]);

        Unit::query()->get()->each(fn (Unit $unit) => $unit->networks()->create(['cidr' => "198.51.100.{$unit->id}/32"]));
        $this->assertSame([], $callouts($this->page()->set('data.chooser_enabled', '0')));
    }

    public function test_limit_to_the_own_network_is_offered_only_with_choosing_switched_off_and_tells_its_price(): void
    {
        Make::unit('one');
        Make::unit('two');
        $this->actingAs(Make::admin());
        $words = 'not even for an admin';

        $page = $this->page()->assertDontSee($words)->assertDontSee('Each page only from its own network');
        $shown = $this->shown($page->set('data.chooser_enabled', '0'));
        foreach ([$words, 'Each page only from its own network', 'already been downloaded'] as $part) {
            $this->assertStringContainsString($part, $shown);
        }
        $this->assertStringContainsString('class="no-unit"', $this->preview($page->set('data.own_network_only', true))['html']);
        $page->call('save')->assertHasNoFormErrors();
        $this->assertTrue(Setting::current()->own_network_only);
    }

    public function test_with_a_single_unit_the_form_tells_that_choosing_has_no_effect(): void
    {
        Make::unit('home');
        $this->actingAs(Make::admin());

        $page = $this->page()->set('data.chooser_enabled', '0')->assertSee('There is a single unit, so this has no effect.');
        $this->assertStringNotContainsString('fi-callout', $this->shown($page));
        $this->assertStringContainsString('Unit home', $this->preview($page)['html']);

        Make::unit('other');
        $this->page()->assertDontSee('There is a single unit, so this has no effect.')->assertSee('not a protection');
    }

    public function test_empty_words_show_the_usual_ones_in_the_language_of_the_page(): void
    {
        $this->actingAs(Make::admin());
        $placeholder = fn (Testable $page, string $field): ?string => HTMLDocument::createFromString($this->shown($page), LIBXML_NOERROR)->querySelector("[id$=\"{$field}\"]")?->getAttribute('placeholder');

        $this->assertSame('Choose a unit', $placeholder($page = $this->page(), 'chooser_title'));
        $this->assertNull($placeholder($page, 'no_unit_title'), 'Only the words in use are asked for.');
        $this->assertSame('Válasszon részleget', $placeholder($page->set('data.locale', 'hu'), 'chooser_title'));
        $this->assertSame('Kérjen segítséget az oldal üzemeltetőjétől.', $placeholder($page->set('data.chooser_enabled', '0'), 'no_unit_text'));
        $this->assertNull($placeholder($page, 'chooser_title'));
    }

    public function test_preview_can_be_seen_in_light_and_in_dark(): void
    {
        Make::unit('one');
        $this->actingAs(Make::admin());

        $page = $this->page();
        $this->assertSame('light', $this->preview($page)['mode']);
        $this->assertSame('dark', $this->preview($page->set('data.preview_mode', 'dark'))['mode']);
        $this->assertSame('dark', $this->preview($page->call('save'))['mode']);
    }

    public function test_half_typed_colour_leaves_the_present_page_in_the_preview(): void
    {
        Make::unit('one');
        $this->actingAs(Make::admin());

        $preview = $this->preview($page = $this->page()->set('data.primary_color', '#12'));
        $this->assertNotNull($preview['hint']);
        $this->assertStringContainsString('--main:#0e7490', $preview['html']);

        foreach (['#12', 'red', '#12345g', 'red;}</style><script>', "#123456\n"] as $wrong) {
            $page->set('data.header_color', $wrong)->call('save')->assertHasFormErrors();
        }
        $this->assertNull(Setting::current()->header_color);
    }

    public function test_ready_made_colours_fill_in_the_form_and_nothing_is_saved_until_then(): void
    {
        Make::unit('one');
        $this->actingAs(Make::admin());
        $before = Screens::everything();
        $page = $this->page()->assertSchemaStateSet(['preset' => Preset::Petrol]);

        foreach (Preset::cases() as $preset) {
            $page->set('data.preset', $preset->value)->assertSchemaStateSet($preset->colours());
        }
        $this->assertSame($before, Screens::everything());
        $this->assertStringContainsString('--main:#475569', $this->preview($page)['html']);

        // One colour changed by hand: it is not the ready-made one any more, and changed back it is.
        $page->set('data.accent_color', '#123456')->assertSchemaStateSet(['preset' => null, 'primary_color' => '#475569']);
        $page->set('data.accent_color', '#0E7490')->assertSchemaStateSet(['preset' => Preset::Slate]);
        $page->set('data.preset', '')->assertSchemaStateSet(['primary_color' => '#475569', 'accent_color' => '#0E7490']);

        $page->set('data.preset', 'plum')->call('save')->assertHasNoFormErrors();
        $this->assertSame(Preset::Plum->colours(), Setting::current()->only(array_keys(Preset::Plum->colours())));
        $this->page()->assertSchemaStateSet(['preset' => Preset::Plum]);
    }

    public function test_hardly_readable_main_colour_is_told_on_the_form(): void
    {
        $this->actingAs(Make::admin());

        $page = $this->page();
        foreach (['#0e7490' => false, '#f2c200' => true, '#003399' => false, '#f2' => false] as $colour => $isTold) {
            $this->assertSame($isTold, str_contains($this->shown($page->set('data.primary_color', $colour)), 'hard to read'), $colour);
        }
    }

    public function test_only_a_real_picture_is_taken_whatever_its_name_is(): void
    {
        $this->actingAs(Make::admin());

        foreach (['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', '<?php echo 1;', str_repeat('x', 300 * 1024)] as $content) {
            $page = $this->page()->fillForm(['logo_file' => $this->file($content)])->call('save');
            $this->assertMatchesRegularExpression('/whole PNG|at most 256 KB\\.(?! About)/', $this->notification()[0].$this->shown($page));
        }

        // Looks like a picture at its start, but is not a whole one.
        $page = $this->page()->fillForm(['logo_file' => $this->file(substr(Pictures::png(), 0, -4))]);
        $this->assertStringContainsString('whole PNG', (string) $this->preview($page)['hint']);
        $page->call('save');
        $this->assertStringContainsString('whole PNG', (string) $this->notification()[0]);
        $this->assertNull(Setting::current()->logo);
    }

    public function test_second_admin_is_warned_and_nothing_is_overwritten(): void
    {
        [$first, $me] = [Make::admin(['name' => 'First']), Make::admin()];
        $this->actingAs($me);
        $page = $this->page()->set('data.title', 'Mine');

        $this->actingAs($first);
        Setting::current()->update(['page_color' => '#e8f0e0', 'title' => 'Theirs', 'logo' => Picture::address(Pictures::png())]);
        $this->actingAs($me);

        $page->call('save');
        [$title, $body] = $this->notification();
        $this->assertStringContainsString('Someone else has changed it', (string) $title);
        $this->assertStringContainsString('First', $body);
        $this->assertSame('Theirs', Setting::current()->title);
        $page->assertSchemaStateSet(['title' => 'Mine', 'page_color' => '#e8f0e0']);

        $page->call('save');
        $this->assertSame(['Mine', '#e8f0e0', Picture::address(Pictures::png())], array_values(Setting::current()->only(['title', 'page_color', 'logo'])));

        // After saving it starts from the new state.
        $page->set('data.title', 'Mine again')->call('save');
        $this->assertSame('Mine again', Setting::current()->title);
    }

    public function test_only_the_admin_has_it(): void
    {
        $editor = Make::editor(Make::unit('one'));
        $this->get('/admin/look')->assertRedirect('/admin/login');
        $this->actingAs($editor);
        $this->get('/admin/look')->assertForbidden();
        $this->get('/admin/links')->assertOk()->assertDontSee('/admin/look');
        $this->assertFalse(LookResource::canAccess());
        Livewire::test(EditLook::class)->assertForbidden();
        $this->assertForbiddenToUser(fn () => Setting::current()->update(['title' => 'x']));

    }

    public function test_admin_finds_it_in_the_menu(): void
    {
        $this->actingAs(Make::admin());
        $this->get('/admin/look')->assertOk();
        $this->get('/admin/links')->assertSee('/admin/look');
    }

    public function test_only_the_admin_can_send_a_file(): void
    {
        $send = fn () => $this->post((string) app(GenerateSignedUploadUrl::class)->forLocal(), ['files' => [UploadedFile::fake()->create('x.png', 1)]], ['Accept' => 'application/json']);
        [$editor, $admin] = [Make::editor(Make::unit('one')), Make::admin()];

        $this->assertSame(403, $send()->getStatusCode());
        $this->actingAs($editor);
        $this->assertSame(403, $send()->getStatusCode());

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($admin);
        Storage::fake('tmp-for-tests');
        $this->assertSame(200, $send()->getStatusCode());
    }

    public function test_log_tells_what_has_changed_in_words(): void
    {
        $this->actingAs(Make::admin());
        $this->page()->fillForm(['font' => 'inter', 'color_scheme' => 'dark', 'locale' => 'hu', 'chooser_enabled' => 0])->call('save');

        $this->assertSame(['Language: (empty) → Magyar', 'Light or dark: Follow the computer → Dark', 'Typeface: Barlow → Inter', 'Choosing a unit: automatic → switched off'], AuditLog::query()->latest('id')->first()->changeLines());
        $this->assertSame([Font::Inter, ColorScheme::Dark], [Setting::current()->font, Setting::current()->color_scheme]);
    }

    private function page(): Testable
    {
        return Livewire::test(EditLook::class);
    }

    private function file(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('logo.png', $content);
    }

    /**
     * @return array{html: string, mode: string, hint: ?string}
     */
    private function preview(Testable $page): array
    {
        $element = HTMLDocument::createFromString($this->shown($page), LIBXML_NOERROR)->querySelector('[x-data="startPagePreview"]');

        return ['html' => $element->getAttribute('data-html'), 'mode' => $element->getAttribute('data-mode'), 'hint' => $element->querySelector('.start-preview-hint')?->textContent];
    }

    /**
     * While typing, only the form is sent back.
     */
    private function shown(Testable $page): string
    {
        return implode("\n", data_get($page->effects, 'partials', [])) ?: $page->html();
    }

    private function html(string $name): string
    {
        $store = app(PageStore::class);

        return (string) $store->page($store->current()['release'], $name);
    }
}
