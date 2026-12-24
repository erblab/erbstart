<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\FooterLinks\FooterLinkResource;
use App\Filament\Resources\Links\LinkResource;
use App\Filament\Resources\Messages\MessageResource;
use App\Filament\Resources\QuickLinks\QuickLinkResource;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Link;
use App\Models\Setting;
use App\StartPage\PageStore;
use Dom\HTMLDocument;
use Filament\Actions\CreateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Tests\Support\Make;
use Tests\Support\Screens;
use Tests\TestCase;

/**
 * The start page next to the form.
 */
class PreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_the_very_page_that_the_visitors_get_after_saving(): void
    {
        [$one, $two] = [Make::unit('one'), Make::unit('two')];
        Setting::current()->update(['locale' => 'hu', 'title' => 'Próba', 'columns' => 2]);
        $category = Make::category();
        Make::link([], ['category_id' => $category->id]);
        $before = $this->page('two');
        $this->actingAs(Make::admin());

        foreach ([
            [LinkResource::class, ['name' => 'Új link', 'category_id' => $category->id, 'url' => ' https://new.example.com ', "own.{$two->id}.note" => 'Second floor', 'badges' => [['label' => 'Badge', 'is_shared' => true]]], '[data-link="2"]'],
            [CategoryResource::class, ['title' => 'Without links'], '[data-category="2"]'],
            [QuickLinkResource::class, ['label' => 'Quick', 'url' => 'https://quick.example.com', 'icon' => 'gear'], '[data-quick="1"]'],
            [FooterLinkResource::class, ['label' => 'Footer', 'url' => 'tel:1'], '[data-footer="1"]'],
            [MessageResource::class, ['title' => 'Message', 'severity' => 'critical'], '[data-message="1"]'],
        ] as [$resource, $data, $mark]) {
            $everything = Screens::everything();
            $published = $this->page('two');
            $page = Screens::open($resource)->mountAction(CreateAction::class)->fillForm($data + ['preview_unit' => $two->id]);

            // Until it is saved, nothing has happened: neither in the database nor for the visitors.
            [$html, $shownMark] = $this->preview($page);
            $this->assertSame($mark, $shownMark);
            $this->assertSame($everything, Screens::everything(), $resource);
            $this->assertSame($published, $this->page('two'));

            Screens::save($page);
            $this->assertSame($this->page('two'), $html, $resource);
        }

        $this->assertNotSame($before, $this->page('two'));
        $this->assertStringContainsString('lang="hu"', $html);
    }

    public function test_it_follows_the_typing_and_the_chosen_unit(): void
    {
        [$one, $two] = [Make::unit('one'), Make::unit('two')];
        $link = Make::link([$two]);
        $this->actingAs(Make::admin());
        $page = Screens::edit(Screens::open(LinkResource::class), $link);

        // It starts with a unit where the link can be seen.
        [$html, $mark, $hint] = $this->preview($page);
        $this->assertStringContainsString('Unit two', $html);
        $this->assertSame("[data-link=\"{$link->id}\"]", $mark);
        $this->assertNull($hint);

        [$html] = $this->preview($page->set('mountedActions.0.data.name', 'Typed'));
        $this->assertStringContainsString('Typed', $html);

        [$html, , $hint] = $this->preview($page->set('mountedActions.0.data.preview_unit', (string) $one->id));
        $this->assertStringContainsString('Unit one', $html);
        $this->assertStringNotContainsString('Typed', $html);
        $this->assertStringContainsString('not on this page now', $hint);

        [$html, , $hint] = $this->preview($page->set('mountedActions.0.data.is_shared', '1'));
        $this->assertStringContainsString('Typed', $html);
        $this->assertNull($hint);
    }

    public function test_as_long_as_it_cannot_be_saved_the_present_page_and_the_reason_are_shown(): void
    {
        Make::unit('one');
        $link = Make::link();
        $this->actingAs(Make::admin());

        $page = Screens::edit(Screens::open(LinkResource::class), $link)->set('mountedActions.0.data.url', 'javascript:alert(1)');
        [$html, , $hint] = $this->preview($page);
        $this->assertSame($this->page('one'), $html);
        $this->assertStringContainsString('This address cannot be saved', $hint);

        [$html, , $hint] = $this->preview($page->set('mountedActions.0.data.url', '')->set('mountedActions.0.data.name', ''));
        $this->assertSame($this->page('one'), $html);
        $this->assertStringContainsString('Name', $hint);
        $this->assertSame('Wiki', Link::sole()->name);

        // Damaged state from the browser is not a reason for an error page, and tells nothing about the inside.
        foreach (['name' => ['x' => ['y']], 'badges' => 'x', 'own' => 'x', 'units' => 'x', 'category_id' => ['x'], 'preview_unit' => ['x']] as $field => $value) {
            $page = Screens::edit(Screens::open(LinkResource::class), $link);
            [$html, , $hint] = $this->preview(rescue(fn () => $page->set("mountedActions.0.data.{$field}", $value), $page, report: false));
            $this->assertStringNotContainsString('App\\', $html.$hint);
        }
    }

    public function test_unit_and_message_have_a_preview_too(): void
    {
        $unit = Make::unit('one');
        $this->actingAs(Make::admin());

        [$html, $mark] = $this->preview(Screens::edit(Screens::open(UnitResource::class), $unit)->set('mountedActions.0.data.name', 'Renamed'));
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $this->assertSame(['Renamed', 'Renamed'], [$document->querySelector('.unit')->textContent, $document->querySelector($mark)->textContent]);

        $page = Screens::open(MessageResource::class)->mountAction(CreateAction::class)->fillForm(['title' => 'Later', 'starts_on' => '2099-01-01']);
        $this->assertStringContainsString('not on this page now', (string) $this->preview($page)[2]);
        $this->assertStringContainsString('Later', $this->preview($page->set('mountedActions.0.data.starts_on', null))[0]);
    }

    /**
     * The icon and the description of a unit are only on the page for choosing, so the preview turns to it.
     */
    public function test_icon_and_description_of_a_unit_are_shown_on_the_page_for_choosing(): void
    {
        [$one] = [Make::unit('one'), Make::unit('two')];
        $this->actingAs(Make::admin());
        $page = Screens::edit(Screens::open(UnitResource::class), $one);
        $this->assertStringContainsString('<span class="unit">Unit one</span>', $this->preview($page)[0]);

        [$html, $mark, $hint] = $this->preview($page->set('mountedActions.0.data.description', 'Papers and letters'));
        $marked = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector($mark);
        $this->assertSame(['/one?remember', 'Papers and letters', null], [$marked->getAttribute('href'), $marked->querySelector('small')->textContent, $hint]);

        $page->set('mountedActions.0.data.preview_unit', 'own');
        $this->assertStringContainsString('<span class="unit">Unit one</span>', $this->preview($page)[0]);
        [$html] = $this->preview($page->set('mountedActions.0.data.icon', 'building'));
        $this->assertStringContainsString('bi bi-building', $html);

        Screens::save($page);
        $this->assertSame($this->page('_choose'), $html);
        $this->assertSame(['building', 'Papers and letters'], array_values($one->fresh()->only(['icon', 'description'])));
    }

    public function test_where_no_unit_can_be_chosen_the_preview_stays_on_the_page_of_the_unit_and_the_form_says_why(): void
    {
        $one = Make::unit('one');
        $this->actingAs(Make::admin());
        $isOfUnit = fn (Testable $page): bool => str_contains($this->preview($page->set('mountedActions.0.data.description', 'Papers'))[0], '<span class="unit">');

        $page = Screens::edit(Screens::open(UnitResource::class), $one);
        $page->assertMountedActionModalSee('There is a single unit, so this has no effect.');
        $this->assertTrue($isOfUnit($page));

        // The second unit is the first one that makes choosing possible.
        $page = Screens::open(UnitResource::class)->mountAction(CreateAction::class)->fillForm(['name' => 'Second', 'slug' => 'second']);
        $this->assertFalse($isOfUnit($page));
        Screens::save($page);

        Setting::current()->update(['chooser_enabled' => false]);
        $page = Screens::edit(Screens::open(UnitResource::class), $one);
        $page->assertMountedActionModalSee('Choosing a unit is switched off at the look, so they are not shown now.');
        $this->assertTrue($isOfUnit($page));
    }

    public function test_without_a_unit_there_is_no_page_to_show(): void
    {
        $this->actingAs(Make::admin());

        $page = Screens::open(CategoryResource::class)->mountAction(CreateAction::class)->fillForm(['title' => 'First']);
        $this->assertSame('', $this->preview($page)[0]);
        $page->assertMountedActionModalSee('The preview appears when there is a unit.');
    }

    /**
     * A script typed into any field stays text, and the frame would not let any script run either.
     */
    public function test_script_stays_text_and_the_frame_runs_nothing(): void
    {
        $unit = Make::unit('one');
        Make::link();
        $evil = '"><script>alert(1)</script><img src=x onerror=alert(1)>\'';
        $this->actingAs(Make::admin());
        $page = Screens::edit(Screens::open(LinkResource::class), Link::sole())
            ->fillForm(['name' => $evil, 'label' => $evil, 'note' => $evil, "own.{$unit->id}.note" => null, 'badges' => [['label' => $evil, 'hint' => $evil, 'is_shared' => true]]]);

        [$html] = $this->preview($page);
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $this->assertSame([1, 0], [$document->querySelectorAll('script')->length, $document->querySelectorAll('img:not(.copyright img), [onerror]')->length]);
        $this->assertStringContainsString($evil, $document->querySelector('[data-link]')->textContent);

        $frame = $this->modal($page)->querySelector('iframe');
        $this->assertSame(['allow-same-origin', '<!DOCTYPE html>'], [$frame->getAttribute('sandbox'), $frame->getAttribute('srcdoc')]);
        $this->assertSame(0, $this->modal($page)->querySelectorAll('img[src=x], [onerror]')->length);
    }

    /**
     * @return array{string, string, ?string} the page, the mark of the item on it, and the hint
     */
    private function preview(Testable $page): array
    {
        $element = $this->modal($page)->querySelector('[x-data="startPagePreview"]');

        return [$element->getAttribute('data-html'), $element->getAttribute('data-mark'), $element->querySelector('.start-preview-hint') ? trim($element->querySelector('.start-preview-hint')->textContent) : null];
    }

    private function modal(Testable $page): HTMLDocument
    {
        // While typing, only the panel is sent back.
        return HTMLDocument::createFromString(implode("\n", data_get($page->effects, 'partials', [])), LIBXML_NOERROR);
    }

    private function page(string $unit): string
    {
        $store = new PageStore($this->pages);

        return (string) $store->page((string) $store->current()['release'], $unit);
    }
}
