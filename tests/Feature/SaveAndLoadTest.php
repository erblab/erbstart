<?php

namespace Tests\Feature;

use App\Exceptions\RuleViolation;
use App\Filament\Pages\SaveAndLoad;
use App\Import\LegacyImport;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Link;
use App\Models\Message;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Rules\Picture;
use App\StartPage\PageStore;
use App\StartPage\Publisher;
use App\Support\Backup;
use App\Transfer\Loader;
use App\Transfer\LoadReport;
use App\Transfer\SavedFile;
use Closure;
use Database\Samples\LegacySample;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Make;
use Tests\Support\Pictures;
use Tests\Support\Screens;
use Tests\TestCase;

/**
 * The content and the look into a file and back.
 */
class SaveAndLoadTest extends TestCase
{
    use RefreshDatabase;

    private const BOTH = [SavedFile::CONTENT, SavedFile::LOOK];

    public function test_loaded_into_an_empty_installation_it_gives_the_same_pages(): void
    {
        $file = $this->sample();
        $pages = $this->pages();
        $this->assertCount(11, $pages);

        $this->startAgain();
        [$report, $isSaved] = $this->load($file);

        $this->assertSame([[], true], [$report->problems, $isSaved]);
        $this->assertSame($pages, $this->pages());
        // And what this one saves is the same file again.
        $this->assertSame(Arr::except(json_decode($file, true), 'saved_at'), Arr::except(json_decode(SavedFile::make(self::BOTH), true), 'saved_at'));
    }

    public function test_file_has_no_users_and_nothing_of_the_trash(): void
    {
        Make::admin(['name' => 'Someone', 'username' => 'someone']);
        Make::editor(Make::unit('one'));
        Make::link([], ['name' => 'Thrown away'])->delete();
        $file = SavedFile::make(self::BOTH);

        foreach (['Someone', 'someone', '$2y$', 'password', 'Thrown away', 'user', '"id"', '_id"', 'created_at'] as $word) {
            $this->assertStringNotContainsString($word, $file);
        }
        $this->assertSame(['program', 'format', 'saved_at', 'look', 'content'], array_keys(json_decode($file, true)));
        $this->assertSame(['program', 'format', 'saved_at', 'look'], array_keys(json_decode(SavedFile::make([SavedFile::LOOK]), true)));
    }

    public function test_it_takes_the_place_of_everything_but_the_users(): void
    {
        $file = $this->sample();
        $pages = $this->pages();
        $green = Unit::query()->where('slug', 'green')->firstOrFail();
        $editor = Make::editor($green, $extra = Make::unit('extra', '198.19.0.0/16'));

        // Changed since: renamed, thrown away, added; a network has moved to another unit.
        $green->update(['name' => 'Renamed']);
        Unit::query()->where('slug', 'bw')->firstOrFail()->delete();
        $moved = Unit::query()->where('slug', 'rw')->firstOrFail()->networks()->firstOrFail();
        $cidr = $moved->cidr;
        $moved->delete();
        $extra->networks()->create(['cidr' => $cidr]);
        Make::link([$extra], ['name' => 'Extra link']);
        Link::query()->where('name', 'Weather')->firstOrFail()->delete();
        Setting::current()->update(['title' => 'Other title', 'logo' => null]);

        [$report, $isSaved] = $this->load($file);

        $this->assertSame([[], true], [$report->problems, $isSaved]);
        $this->assertSame($pages, $this->pages());
        $this->assertSame([], array_map(fn (string $class): int => $class::onlyTrashed()->count(), [Unit::class, Link::class, Category::class]) === [0, 0, 0] ? [] : ['trash']);
        $this->assertSame([$green->id], $editor->fresh()->unitIds(), 'Who edits a unit still does.');
        $this->assertStringContainsString('Unit extra', $report->remarks[0]['text']);
    }

    public function test_only_the_chosen_part_is_loaded(): void
    {
        $file = $this->sample();
        $this->startAgain();
        Make::unit('mine');
        Setting::current()->update(['title' => 'Mine']);

        [$report] = $this->load($file, [SavedFile::LOOK]);
        $this->assertSame([], $report->counts);
        $this->assertSame(['mine'], Unit::query()->pluck('slug')->all());
        $this->assertSame('Árvíztűrő start', Setting::current()->title);

        Setting::current()->update(['title' => 'Mine']);
        $this->load($file, [SavedFile::CONTENT]);
        $this->assertSame(['rw', 'bw', 'green'], Unit::query()->orderBy('sort_order')->pluck('slug')->all());
        $this->assertSame('Mine', Setting::current()->title);

        [$report] = $this->load(SavedFile::make([SavedFile::LOOK]), [SavedFile::CONTENT]);
        $this->assertCount(1, $report->problems);
    }

    /**
     * The content takes the place of what there is, so what an older file does not know becomes empty.
     */
    public function test_file_of_an_earlier_version_can_be_loaded_without_the_newer_fields_of_a_unit(): void
    {
        Make::unit('one')->update(['icon' => 'building', 'description' => 'Papers and letters']);
        $data = json_decode(SavedFile::make([SavedFile::CONTENT]), true);
        $this->assertSame(['building', 'Papers and letters'], array_values(Arr::only($data['content']['units'][0], ['icon', 'description'])));
        Arr::forget($data, ['content.units.0.icon', 'content.units.0.description']);

        [$report, $isSaved] = $this->load(json_encode($data));

        $this->assertSame([[], [], true], [$report->problems, $report->remarks, $isSaved]);
        $this->assertSame(['Unit one', null, null], array_values(Unit::sole()->only(['name', 'icon', 'description'])));
    }

    /**
     * A theme can be a file with only a few lines.
     */
    public function test_what_the_look_does_not_name_stays(): void
    {
        Setting::current()->update(['title' => 'Mine', 'columns' => 5, 'accent_color' => '#c08a00']);

        [$report, $isSaved] = $this->load(json_encode(['program' => 'erbstart', 'format' => 1, 'look' => ['primary_color' => '#7a1f5c', 'accent_color' => null]]));

        $this->assertSame([[], true], [$report->problems, $isSaved]);
        $this->assertSame(['Mine', 5, '#7a1f5c', null], array_values(Setting::current()->only(['title', 'columns', 'primary_color', 'accent_color'])));
    }

    public function test_trial_run_changes_nothing_and_publishes_nothing(): void
    {
        $file = $this->sample();
        Make::unit('extra');
        $before = Screens::everything();
        $release = $this->store()->current()['release'];

        [$report, $isSaved] = $this->load($file, save: false);

        $this->assertFalse($isSaved);
        $this->assertSame(['now' => 4, 'file' => 3], $report->counts['units']);
        $this->assertSame(['now' => 7, 'file' => 7], $report->counts['links']);
        $this->assertSame(['now' => 4, 'file' => 4], $report->counts['badges']);
        $this->assertSame($before, Screens::everything());
        $this->assertSame($release, $this->store()->current()['release']);
    }

    /**
     * Every value goes through the same rules as on the screens, and a single fault stops it all.
     */
    #[DataProvider('faults')]
    public function test_faulty_file_changes_nothing(string $group): void
    {
        $file = $this->sample();
        $before = Screens::everything();
        $release = $this->store()->current()['release'];

        foreach (self::allFaults() as $name => [$spoil]) {
            if (strstr("{$name}:", ':', true) !== $group) {
                continue;
            }

            if (is_string($spoil)) {
                $spoiled = $spoil;
            } else {
                $data = json_decode($file, true);
                $spoil($data);
                $spoiled = json_encode($data);
            }

            [$report, $isSaved] = $this->load($spoiled);
            $this->assertFalse($isSaved, $name);
            $this->assertNotSame([], $report->problems, $name);
            // Refused for the very fault that was put there, not for something else.
            if (str_contains($group, '.') || $group === 'look') {
                $this->assertStringStartsWith((string) preg_replace('/\.(\d+)/', '[$1]', $group), $report->problems[0]['place'], $name);
            }
            $this->assertSame($before, Screens::everything(), $name);
            $this->assertSame($release, $this->store()->current()['release'], $name);
        }
    }

    public static function faults(): array
    {
        return collect(self::allFaults())->keys()->map(fn (string $name): string => strstr("{$name}:", ':', true))->unique()->mapWithKeys(fn (string $group): array => [$group => [$group]])->all();
    }

    /**
     * What is wrong, by a name whose first part is the group it is tried in.
     *
     * @return iterable<string, array{Closure|string}>
     */
    private static function allFaults(): iterable
    {
        $script = '<script>alert(1)</script>';

        yield 'file: empty' => [''];
        yield 'file: not JSON' => ['{"program": "erbstart",'];
        yield 'file: a number' => ['5'];
        yield 'file: another program' => ['{"program": "other", "format": 1, "content": {}}'];
        yield 'file: no format' => ['{"program": "erbstart", "content": {}}'];
        yield 'file: newer format' => ['{"program": "erbstart", "format": 2, "look": {"title": "x"}}'];
        yield 'file: nothing in it' => ['{"program": "erbstart", "format": 1}'];
        yield 'file: very deep' => ['{"program": "erbstart", "format": 1, "look": '.str_repeat('[', 1000).str_repeat(']', 1000).'}'];

        foreach (['title' => [null, '', 5, ['x'], str_repeat('x', 256)], 'logo_text' => [str_repeat('x', 61), ['x']], 'primary_color' => ['red', "red;}{$script}", 5, ['#ffffff'], "#ffffff\n"], 'header_color' => ['#fff'], 'accent_color' => ['x'], 'page_color' => ['#1234567'],
            'header_gradient' => ['yes', null, 1], 'font' => ['Comic', null, "inter\" onload=\"{$script}", ['inter']], 'columns' => [0, 6, '3', null, 2.5], 'locale' => [5, ['hu']], 'color_scheme' => ['pink', null], 'chooser_enabled' => ['yes', null, 0], 'own_network_only' => ['no', null, 1], 'chooser_title' => [str_repeat('x', 256), ['x']], 'chooser_text' => [str_repeat('x', 501), 5], 'no_unit_title' => [str_repeat('x', 256), 5], 'no_unit_text' => [str_repeat('x', 501), ['x']],
            'logo' => ['https://example.com/logo.png', 'data:image/svg+xml;base64,'.base64_encode("<svg>{$script}</svg>"), 'data:image/png;base64,'.base64_encode($script), 'data:image/png;base64,'.base64_encode(Pictures::png().$script), '" onerror="alert(1)', 5]] as $field => $values) {
            foreach ($values as $index => $value) {
                yield "look: {$field} {$index}" => [function (array &$data) use ($field, $value): void {
                    $data['look'][$field] = $value;
                }];
            }
        }

        $places = [
            'units.0' => ['name' => ['', null, ['x']], 'slug' => ['', 'Red', 'admin', '../x', null, 'x"><script>'], 'short_name' => [str_repeat('x', 33)], 'icon' => ['x"><script>', 'A B', 5], 'description' => [str_repeat('x', 121), ['x']], 'download_enabled' => ['yes', null], 'networks' => [['198.18.2'], ['x'], 'x', [5], [['x']], ['0.0.0.0/99'], ['203.0.113.0/24'], ['10.0.0.0/8', '10.0.0.0/8']]],
            'messages.0' => ['title' => [null, ['x']], 'body' => [str_repeat('x', 5001), 5], 'severity' => ['danger', null, ['info']], 'starts_on' => ['soon', '2027-02-30', '2099-01-01', 5], 'is_active' => ['yes', null], 'is_shared' => [null, 'x'], 'units' => [['nowhere'], 'bw', null, [5], [['unit' => 'bw']]]],
            'quick_links.0' => ['label' => [null, ''], 'url' => ['javascript:alert(1)', "java\nscript:alert(1)", 'data:text/html,x', null, 'x', ['https://example.com']], 'icon' => ['x"><script>', 'A B', 5], 'units' => [['nowhere'], ['bw', 'bw ']]],
            'footer_links.0' => ['url' => ['vbscript:x', 'file:///etc/passwd'], 'icon' => ['"onload']],
            'categories.0' => ['title' => [null, '', ['x']], 'icon' => ['<i>'], 'column' => [0, 6, '1', null], 'links' => ['x', [5], [['name' => 'x']], ['x' => []]]],
            'categories.0.links.1' => ['name' => [null, ''], 'url' => ['javascript:alert(1)', 'JaVaScRiPt:alert(1)', ' javascript:alert(1)', 5], 'help_url' => ['javascript:alert(1)'], 'help_text' => [str_repeat('x', 2001), ['x']], 'note' => ['[x](javascript:alert(1))', str_repeat('x', 2001)], 'is_highlighted' => ['yes'],
                'is_shared' => [1], 'units' => [['rw'], [['unit' => 'nowhere']], [['unit' => 'rw', 'url' => 'javascript:alert(1)']], [['unit' => 'rw', 'note' => '[x](javascript:alert(1))']], [['unit' => 'rw', 'url' => ['x']]], 'x'], 'badges' => ['x', null, ['x' => []]]],
            'categories.0.links.1.badges.0' => ['label' => [null], 'url' => ['javascript:alert(1)', ['x']], 'hint' => [str_repeat('x', 256)], 'is_shared' => [null], 'units' => [['nowhere']]],
        ];

        foreach ($places as $place => $fields) {
            foreach ($fields as $field => $values) {
                foreach ($values as $index => $value) {
                    yield "{$place}: {$field} {$index}" => [fn (array &$data) => Arr::set($data, "content.{$place}.{$field}", $value)];
                }
            }

            yield "{$place}: not a row" => [fn (array &$data) => Arr::set($data, "content.{$place}", 'x')];
        }

        foreach (['units', 'messages', 'quick_links', 'categories', 'footer_links'] as $table) {
            yield "content: no {$table}" => [function (array &$data) use ($table): void {
                unset($data['content'][$table]);
            }];
        }

        yield 'content: a list' => [function (array &$data): void {
            $data['content'] = [1, 2];
        }];
        yield 'content: a unit twice' => [function (array &$data): void {
            $data['content']['units'][] = $data['content']['units'][0];
        }];
        yield 'content: too many items' => [function (array &$data): void {
            $data['content']['footer_links'] = array_fill(0, 5001, ['label' => 'x', 'url' => 'https://example.com', 'icon' => null, 'is_shared' => true, 'units' => []]);
        }];
    }

    public function test_what_no_page_can_be_made_of_is_not_loaded_either(): void
    {
        $file = $this->sample();
        $this->startAgain();
        $before = Screens::everything();

        foreach ([new RuleViolation('Not on the page'), new \RuntimeException('pages/incomplete: unit')] as $exception) {
            $this->mock(Publisher::class, fn (MockInterface $publisher) => $publisher->shouldReceive('check')->andThrow($exception)->shouldReceive('afterSave'));
            [$report, $isSaved] = $this->load($file);

            $this->assertFalse($isSaved);
            $this->assertStringContainsString('No start page', $report->problems[0]['text']);
            $this->assertStringNotContainsString('pages/', $report->problems[0]['text']);
            $this->assertSame($before, Screens::everything());
        }
    }

    public function test_every_fault_is_told_with_its_place(): void
    {
        $data = json_decode($this->sample(), true);
        $data['look']['font'] = 'Comic';
        $data['content']['units'][1]['networks'][] = 'x';
        $data['content']['categories'][0]['title'] = '';
        $data['content']['categories'][2]['links'][0]['url'] = 'javascript:alert(1)';

        [$report] = $this->load(json_encode($data), save: false);

        $this->assertSame(['look', 'units[1].networks', 'categories[0]', 'categories[2].links[0] Weather'], array_column($report->problems, 'place'), 'What is in a faulty category gives no message of its own.');
        $this->assertStringContainsString('Typeface', $report->problems[0]['text']);
    }

    public function test_script_and_odd_characters_stay_text_after_loading_too(): void
    {
        $odd = "\"'><script>alert(1)</script><img src=x onerror=alert(1)> {{ 7*7 }} </title></style> ő🙂";
        $data = json_decode($this->sample(), true);
        $data['look']['title'] = $odd;
        $data['content']['units'][0]['name'] = $odd;
        $data['content']['messages'] = [['title' => $odd, 'body' => $odd, 'severity' => 'info', 'starts_on' => null, 'ends_on' => null, 'is_active' => true, 'is_shared' => true, 'units' => []]];
        $data['content']['categories'][0]['title'] = $odd;
        $data['content']['categories'][0]['links'][0] = ['name' => $odd, 'label' => $odd, 'note' => $odd, 'help_text' => $odd] + $data['content']['categories'][0]['links'][0];

        [$report, $isSaved] = $this->load(json_encode($data));
        $this->assertSame([[], true], [$report->problems, $isSaved]);
        $this->assertSame($odd, Setting::current()->title);

        foreach (['rw', 'rw_download'] as $name) {
            $html = (string) $this->store()->page($this->store()->current()['release'], $name);
            $this->assertStringNotContainsString('<script>alert', $html);
            $this->assertStringNotContainsString('<img src=x', $html);
        }
    }

    public function test_unknown_language_and_unknown_fields_are_only_remarks(): void
    {
        $data = json_decode($this->sample(), true);
        $data['look']['locale'] = 'xx';
        $data['look']['wallpaper'] = 'x';
        $data['content']['categories'][0]['links'][0]['price'] = 5;

        [$report, $isSaved] = $this->load(json_encode($data));

        $this->assertTrue($isSaved);
        $this->assertNull(Setting::current()->locale);
        $this->assertSame(['look.locale', 'look', 'categories[0].links[0] Helpdesk'], array_column($report->remarks, 'place'));
    }

    public function test_admin_saves_a_file_on_the_screen(): void
    {
        $this->sample();
        $this->actingAs(Make::admin());

        $page = Livewire::test(SaveAndLoad::class)->callAction('save')->assertHasNoFormErrors();
        $download = data_get($page->effects, 'download');
        $this->assertStringStartsWith('erbstart-', $download['name']);
        $this->assertStringEndsWith('.json', $download['name']);
        $this->assertSame(['look', 'content'], array_keys(array_slice(json_decode(base64_decode($download['content']), true), 3)));
        $this->assertSame('saved_file', AuditLog::query()->latest('id')->first()->event);

        $page->set('save.parts', [SavedFile::LOOK])->callAction('save');
        $this->assertArrayNotHasKey('content', json_decode(base64_decode(data_get($page->effects, 'download.content')), true));
    }

    public function test_loading_on_the_screen_needs_a_trial_run_of_the_same_file_and_makes_a_backup_before(): void
    {
        $backup = $this->fakeBackup();
        $file = $this->sample();
        $this->startAgain();
        $this->actingAs(Make::admin());
        $page = $this->upload($file)->assertActionHidden('load');
        $before = Screens::everything();

        $page->callAction('check')->assertSee('The file is good')->assertActionVisible('load');
        $this->assertSame($before, Screens::everything());
        $this->assertSame(0, $backup->made);

        // Another choice or another file has to be tried again.
        $page->set('load.parts', [SavedFile::LOOK])->assertActionHidden('load')->set('load.parts', self::BOTH)->callAction('check');
        $page->set('load.file', [])->assertActionHidden('load');

        // Even if the browser changes the choice in a way that the page does not notice.
        $page = $this->upload($file)->set('load.parts', [SavedFile::LOOK])->callAction('check');
        $page->set('load', ['parts' => self::BOTH] + $page->get('load'))->call('mountAction', 'load')->call('callMountedAction');
        $this->assertSame([0, 0], [$backup->made, Unit::count()]);

        $page = $this->upload($file)->callAction('check')->callAction('load');
        [$title, $body] = $this->notification();
        $this->assertSame('Loaded', $title);
        $this->assertStringContainsString('before.sqlite', $body);
        $this->assertSame([1, 0], [$backup->made, $backup->unitsThen], 'The backup is of the state before.');
        $this->assertSame(3, Unit::count());
        $this->assertSame('loaded_file', AuditLog::query()->latest('id')->first()->event);
        $page->assertActionHidden('load');
    }

    public function test_without_a_backup_nothing_is_loaded(): void
    {
        $this->fakeBackup(fails: true);
        $file = $this->sample();
        $this->startAgain();
        $this->actingAs(Make::admin());

        $this->upload($file)->callAction('check')->callAction('load');

        $this->assertStringContainsString('backup could not be made', (string) $this->notification()[0]);
        $this->assertSame(0, Unit::count());
    }

    public function test_faulty_file_cannot_be_loaded_on_the_screen_and_its_text_stays_text(): void
    {
        $this->fakeBackup();
        $this->actingAs(Make::admin());
        $file = json_encode(['program' => 'erbstart', 'format' => 1, 'content' => ['units' => [['name' => 'x', 'slug' => 'x', 'short_name' => null, 'download_enabled' => true, 'networks' => ['<script>alert(1)</script>']]],
            'messages' => [], 'quick_links' => [], 'categories' => [], 'footer_links' => []]]);

        $page = $this->upload($file)->callAction('check')->assertSee('The file has faults')->assertActionHidden('load')->assertDontSee('<script>alert(1)</script>', escape: false);
        $page->assertSee('<script>alert(1)</script>');
        $this->upload('not even JSON')->callAction('check')->assertSee('This is not a file saved by this program');

        // The browser cannot claim either that it has been tried.
        $this->upload($file)->call('mountAction', 'load')->call('callMountedAction');
        $this->assertSame(0, Unit::count());
    }

    public function test_only_the_admin_has_it(): void
    {
        $editor = Make::editor(Make::unit('one'));
        $this->get('/admin/save-and-load')->assertRedirect('/admin/login');
        $this->actingAs($editor);
        $this->get('/admin/save-and-load')->assertForbidden();
        $this->get('/admin/links')->assertDontSee('save-and-load');
        Livewire::test(SaveAndLoad::class)->assertForbidden();
    }

    public function test_admin_finds_it_in_the_menu(): void
    {
        $this->actingAs(Make::admin());
        $this->get('/admin/save-and-load')->assertOk();
        $this->get('/admin/links')->assertSee('save-and-load');
    }

    /**
     * An invented collection with one of everything, saved into a file.
     */
    private function sample(): string
    {
        // Published only once, otherwise it would take long.
        return DB::transaction(self::makeSample(...));
    }

    private static function makeSample(): string
    {
        (new LegacyImport(LegacySample::good()))->run(save: true);
        [$red, $blue] = Unit::query()->orderBy('id')->get()->all();
        Setting::current()->update(['title' => 'Árvíztűrő start', 'logo_text' => 'Sample company', 'logo_subtext' => 'Second line', 'logo' => Picture::address(Pictures::png()), 'header_color' => '#114422', 'accent_color' => '#c08a00', 'page_color' => '#e8f0e0', 'header_gradient' => true, 'font' => 'inter', 'locale' => 'hu',
            'chooser_enabled' => false, 'own_network_only' => true, 'chooser_title' => 'Where do you work?', 'chooser_text' => 'Choose one', 'no_unit_title' => 'Unknown computer', 'no_unit_text' => "Call us:\n555-0100"]);
        Message::query()->where('title', 'New printer')->firstOrFail()->update(['is_active' => true]);
        Make::content(Message::class, [$blue], ['title' => 'Always', 'severity' => 'critical', 'starts_on' => '2020-01-01']);
        Link::query()->where('name', 'Drawings')->firstOrFail()->update(['help_text' => "First line\nSecond line", 'note' => '**Bold** and [link](https://example.com/a)', 'is_highlighted' => true]);
        $red->update(['download_enabled' => false, 'icon' => 'building', 'description' => 'Papers and letters']);
        Make::category('Empty one');
        // Another order than that of the ids.
        Unit::reorder([$red->id, $blue->id]);
        Link::reorder(array_reverse(Category::query()->firstOrFail()->links()->pluck('id')->all()));
        [$daily, $work, $other, $empty] = Category::query()->orderBy('id')->pluck('id')->all();
        Category::reorder([$daily, $empty, $other, $work]);

        return SavedFile::make(self::BOTH);
    }

    private function startAgain(): void
    {
        foreach (['link_unit', 'badge_unit', 'quick_link_unit', 'footer_link_unit', 'message_unit', 'user_unit', 'unit_networks', 'badges', 'links', 'categories', 'quick_links', 'footer_links', 'messages', 'units', 'users', 'settings'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('settings')->insert(['title' => 'erbstart', 'columns' => 3, 'color_scheme' => 'system']);
        $this->assertSame([0, 0, 0, 'erbstart'], [Unit::count(), Link::count(), User::count(), Setting::current()->title]);
    }

    /**
     * @param  list<string>  $parts
     * @return array{LoadReport, bool}
     */
    private function load(string $file, array $parts = self::BOTH, bool $save = true): array
    {
        return app(Loader::class)->run($file, $parts, $save);
    }

    /**
     * Every page and the map, without the ids, which differ everywhere.
     *
     * @return array<string, mixed>
     */
    private function pages(): array
    {
        $current = $this->store()->current();
        $pages = [];

        foreach (glob("{$this->pages}/releases/{$current['release']}/*.html") as $file) {
            $pages[basename($file)] = preg_replace('/ data-(link|category|quick|footer|message)="\d+"/', ' data-$1', file_get_contents($file));
        }

        return $pages + ['units' => $current['units'], 'networks' => collect($current['networks'])->sort()->values()->all(), 'style' => $current['style'], 'chooser' => $current['chooser'], 'own_network_only' => $current['own_network_only']];
    }

    private function store(): PageStore
    {
        return app(PageStore::class);
    }

    private function upload(string $content): Testable
    {
        Storage::fake('local');

        return Livewire::test(SaveAndLoad::class)->set('load.file', [UploadedFile::fake()->createWithContent('saved.json', $content)]);
    }

    /**
     * SQLite cannot copy a database in the middle of a transaction, and every test runs in one; see BackupTest.
     */
    private function fakeBackup(bool $fails = false): Backup
    {
        $backup = new class($fails) extends Backup
        {
            public int $made = 0;

            public ?int $unitsThen = null;

            public function __construct(private readonly bool $fails) {}

            public function make(?string $file = null): string
            {
                if ($this->fails) {
                    throw new \RuntimeException('disk full');
                }

                $this->made++;
                $this->unitsThen = DB::table('units')->count();

                return '/backups/before.sqlite';
            }
        };
        $this->app->instance(Backup::class, $backup);

        return $backup;
    }
}
