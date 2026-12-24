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
use App\Models\UnitNetwork;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Make;
use Tests\TestCase;

class ContentRulesTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('moments')]
    public function test_message_is_visible_from_the_start_of_the_first_day_to_the_end_of_the_last(?string $from, ?string $to, string $utc, bool $visible): void
    {
        Message::create(['title' => 'x', 'starts_on' => $from, 'ends_on' => $to]);

        $this->assertSame($visible, Message::current(CarbonImmutable::parse($utc, 'UTC'))->exists());
    }

    /**
     * Local time is Europe/Budapest: UTC+1 in winter, UTC+2 in summer.
     */
    public static function moments(): array
    {
        return [
            'last moment before the first day' => ['2027-01-10', '2027-01-12', '2027-01-09 22:59:59', false],
            'first moment of the first day' => ['2027-01-10', '2027-01-12', '2027-01-09 23:00:00', true],
            'last moment of the last day' => ['2027-01-10', '2027-01-12', '2027-01-12 22:59:59', true],
            'first moment after the last day' => ['2027-01-10', '2027-01-12', '2027-01-12 23:00:00', false],
            'summer time, before midnight' => ['2027-07-01', '2027-07-01', '2027-07-01 21:59:59', true],
            'summer time, after midnight' => ['2027-07-01', '2027-07-01', '2027-07-01 22:00:00', false],
            'spring clock change, start' => ['2027-03-28', '2027-03-28', '2027-03-27 23:00:00', true],
            'spring clock change, end' => ['2027-03-28', '2027-03-28', '2027-03-28 22:00:00', false],
            'autumn clock change, start' => ['2027-10-31', '2027-10-31', '2027-10-30 22:00:00', true],
            'autumn clock change, end' => ['2027-10-31', '2027-10-31', '2027-10-31 22:59:59', true],
            'leap day' => ['2028-02-29', '2028-02-29', '2028-02-29 12:00:00', true],
            'no first day' => [null, '2027-01-12', '1990-01-01 00:00:00', true],
            'no last day' => ['2027-01-10', null, '2099-01-01 00:00:00', true],
            'no days at all' => [null, null, '2027-01-01 00:00:00', true],
        ];
    }

    public function test_inactive_message_is_not_visible_and_the_days_must_be_in_order(): void
    {
        Message::create(['title' => 'x', 'is_active' => false]);

        $this->assertFalse(Message::current()->exists());
        $this->assertRefused(fn () => Message::create(['title' => 'x', 'starts_on' => '2027-01-02', 'ends_on' => '2027-01-01']));
        $this->assertRefused(fn () => Message::create(['title' => 'x', 'starts_on' => '2027-02-30']));
    }

    public function test_only_safe_addresses_can_be_saved(): void
    {
        $link = Make::link();
        $unit = Make::unit('a');
        $fields = [
            fn (string $url) => $link->fresh()->update(['url' => $url]),
            fn (string $url) => $link->fresh()->update(['help_url' => $url]),
            fn (string $url) => LinkUnit::updateOrCreate(['link_id' => $link->id, 'unit_id' => $unit->id], ['url' => $url]),
            fn (string $url) => Badge::create(['link_id' => $link->id, 'label' => 'x', 'url' => $url]),
            fn (string $url) => QuickLink::create(['label' => 'x', 'url' => $url]),
            fn (string $url) => FooterLink::create(['label' => 'x', 'url' => $url]),
        ];

        foreach ($fields as $number => $save) {
            foreach (['https://example.com/a?b=c#d', 'http://intranet', 'HTTPS://EXAMPLE.COM', 'mailto:office@example.com', 'tel:+12025550123', 'sip:100@example.com', 'ftp://files.example.com', 'ftps://files.example.com'] as $url) {
                $save($url);
            }

            foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', "java\nscript:alert(1)", ' javascript:alert(1)', "\x01javascript:alert(1)", 'data:text/html,<script>alert(1)</script>', 'vbscript:x', 'file:///etc/passwd', '//example.com', '/admin', 'example.com', 'https:', 'https://', 'http:example.com', "https://example.com\n", 'mailto:'] as $url) {
                $this->assertRefused(fn () => $save($url), "field {$number}: ".json_encode($url));
            }
        }
    }

    public function test_links_in_a_note_can_only_have_safe_addresses(): void
    {
        $link = Make::link();
        $unit = Make::unit('a');

        foreach ([
            fn (string $url) => $link->fresh()->update(['note' => "Read [this]({$url})."]),
            fn (string $url) => LinkUnit::updateOrCreate(['link_id' => $link->id, 'unit_id' => $unit->id], ['note' => "**[This]({$url})**"]),
        ] as $number => $save) {
            $save('https://example.com/a_(b)?c=d');
            $save('mailto:office@example.com');

            foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', '//example.com', '/admin', 'example.com', 'https://'] as $url) {
                $this->assertRefused(fn () => $save($url), "field {$number}: {$url}");
            }
        }
    }

    public function test_narrower_network_wins(): void
    {
        $wide = Make::unit('wide', '198.18.0.0/16', '2001:db8::/32');
        $narrow = Make::unit('narrow', '198.18.100.0/24', '2001:db8:0:1::/64');
        $single = Make::unit('single', '198.18.100.7', '2001:db8:0:1::7/128');

        foreach ([
            '198.18.7.1' => $wide, '198.18.100.1' => $narrow, '198.18.100.7' => $single, '::ffff:198.18.100.7' => $single,
            '2001:db8:ffff::1' => $wide, '2001:db8:0:1::1' => $narrow, '2001:DB8:0:1::7' => $single,
        ] as $address => $unit) {
            $this->assertTrue($unit->is(Unit::forAddress($address)), $address);
        }

        foreach (['203.0.113.1', '2001:db9::1', '', 'not an address'] as $address) {
            $this->assertNull(Unit::forAddress($address), $address);
        }
    }

    public function test_similar_networks_are_not_mixed_up(): void
    {
        $two = Make::unit('two', '198.19.2.0/24');
        $twenty = Make::unit('twenty', '198.19.20.0/24');
        $twoHundred = Make::unit('two-hundred', '198.19.200.0/24');

        $this->assertTrue($two->is(Unit::forAddress('198.19.2.9')));
        $this->assertTrue($twenty->is(Unit::forAddress('198.19.20.9')));
        $this->assertTrue($twoHundred->is(Unit::forAddress('198.19.200.9')));
        $this->assertNull(Unit::forAddress('198.19.22.9'));
    }

    public function test_same_network_cannot_belong_to_two_units(): void
    {
        $one = Make::unit('one', '192.0.2.0/24', '2001:db8::/32');
        $two = Make::unit('two');

        foreach (['192.0.2.0/24', '192.0.2.77/24', '::ffff:192.0.2.0/120', '2001:DB8:0::/32', '2001:db8::1/32'] as $same) {
            $exception = $this->assertRefused(fn () => $two->networks()->create(['cidr' => $same]), $same);
            $this->assertStringContainsString('Unit one', $exception->getMessage());
        }

        // Part of it is fine, that is what "narrower wins" is for.
        $two->networks()->create(['cidr' => '192.0.2.0/25']);
        $this->assertSame(['192.0.2.0/24', '2001:db8::/32', '192.0.2.0/25'], UnitNetwork::orderBy('id')->pluck('cidr')->all());

        // The network of a unit in the trash is still taken, otherwise the unit could not come back.
        $one->delete();
        $this->assertRefused(fn () => $two->networks()->create(['cidr' => '192.0.2.0/24']));
        $this->assertNull(Unit::forAddress('192.0.2.200'));
    }

    public function test_only_real_networks_can_be_saved(): void
    {
        $unit = Make::unit('one');

        foreach (['', '192.0.2', '192.0.2.', '192.0.2.0/33', '192.0.2.0/-1', '192.0.2.256/24', '2001:db8::/129', '192.0.2.0/24, 198.51.100.0/24', '192.0.2.*', 'example.com', "192.0.2.0/24\n<b>"] as $wrong) {
            $this->assertRefused(fn () => $unit->networks()->create(['cidr' => $wrong]), json_encode($wrong));
        }

        $this->assertSame(0, UnitNetwork::count());
    }

    public function test_two_units_cannot_have_the_same_address_part(): void
    {
        $one = Make::unit('sales');

        $exception = $this->assertRefused(fn () => Unit::create(['name' => 'Second', 'slug' => 'sales']));
        $this->assertStringContainsString('"sales" already belongs to "Unit sales"', $exception->getMessage());

        $two = Make::unit('support');
        $this->assertRefused(fn () => $two->update(['slug' => 'sales']));
        $this->assertSame('support', $two->fresh()->slug);

        $one->delete();
        $exception = $this->assertRefused(fn () => Unit::create(['name' => 'Third', 'slug' => 'sales']));
        $this->assertStringContainsString('in the trash', $exception->getMessage());

        // A folder of the web server with the same name would come before the page of the unit.
        $folders = array_map(basename(...), glob(public_path('*'), GLOB_ONLYDIR) ?: []);
        $this->assertContains('css', $folders);

        foreach (['', 'Sales', 'sa les', '../x', 'á', 'admin', 'livewire', ...$folders] as $wrong) {
            $this->assertRefused(fn () => Unit::create(['name' => 'x', 'slug' => $wrong]), $wrong);
        }
    }

    public function test_link_can_do_without_an_address(): void
    {
        $link = Make::link([], ['url' => '']);

        $this->assertNull($link->url);
        $this->assertNull($link->urlFor(Make::unit('a')));
    }

    public function test_category_with_links_cannot_be_deleted(): void
    {
        [$full, $empty] = [Make::category('Full'), Make::category('Empty')];
        $link = Make::link([], ['category_id' => $full->id]);

        $exception = $this->assertRefused(fn () => $full->delete());
        $this->assertStringContainsString('Links: 1', $exception->getMessage());
        $this->assertNotSoftDeleted($full);

        // A link in the trash would come back into nothing, so it counts as well, and the message says where it is.
        $link->delete();
        $this->assertStringContainsString('in the trash: 1', $this->assertRefused(fn () => $full->delete())->getMessage());

        $link->restore();
        $link->update(['category_id' => $empty->id]);
        $full->delete();
        $this->assertSoftDeleted($full);
        $this->assertRefused(fn () => $link->update(['category_id' => $full->id]), 'link into a deleted category');
    }

    public function test_new_categories_and_their_links_survive_reordering(): void
    {
        [$one, $two] = [Category::create(['title' => 'One']), Category::create(['title' => 'Two'])];
        $links = collect([$one, $one, $two])->map(fn (Category $category, int $i): Link => Make::link([], ['category_id' => $category->id, 'name' => "Link {$i}"]));

        $this->assertNotSame($one->id, $two->id);
        $this->assertSame([1, 2], [$one->sort_order, $two->sort_order]);
        $this->assertSame(['One', 'Two'], Category::orderBy('sort_order')->pluck('title')->all());

        Category::reorder([$two->id, $one->id]);
        Link::reorder([$links[2]->id, $links[0]->id, $links[1]->id]);

        $this->assertSame(['Two', 'One'], Category::orderBy('sort_order')->pluck('title')->all());
        $this->assertSame(['Link 2', 'Link 0', 'Link 1'], Link::orderBy('sort_order')->pluck('name')->all());
        $this->assertSame([2, 1], [$one->links()->count(), $two->links()->count()]);

        // Editing after reordering, with the copies loaded before it, changes the right one and keeps the new order.
        $one->update(['title' => 'One, renamed']);
        $links[0]->delete();
        $this->assertSame(['Two', 'One, renamed'], Category::orderBy('sort_order')->pluck('title')->all());
        $this->assertSame(['Link 2', 'Link 1'], Link::orderBy('sort_order')->pluck('name')->all());
    }

    public function test_reordering_shares_out_only_the_places_of_the_listed_ones(): void
    {
        $ids = collect(['A', 'B', 'C', 'D', 'E'])->map(fn (string $title): int => Make::category($title)->id);
        $logs = DB::table('audit_logs')->count();

        // D and B change places; the ones left out do not move, unknown and repeated ids do not matter.
        Category::reorder([$ids[3], 9999, $ids[1], $ids[3]]);

        $this->assertSame(['A', 'D', 'C', 'B', 'E'], Category::orderBy('sort_order')->pluck('title')->all());
        $this->assertSame([[$ids[1], 'updated'], [$ids[3], 'updated']], DB::table('audit_logs')->skip($logs)->take(9)->orderBy('id')->get()->map(fn (object $log): array => [$log->subject_id, $log->event])->sort()->values()->all());

        Category::reorder($ids->all());
        $this->assertSame(['A', 'B', 'C', 'D', 'E'], Category::orderBy('sort_order')->pluck('title')->all());

        $logs = DB::table('audit_logs')->count();
        Category::reorder($ids->all());
        $this->assertSame($logs, DB::table('audit_logs')->count(), 'The same order again is not a change.');
    }

    public function test_reordering_works_even_if_two_had_the_same_place(): void
    {
        $ids = collect(['A', 'B', 'C', 'D'])->map(fn (string $title): int => Make::category($title)->id);
        DB::table('categories')->whereIn('id', [$ids[1], $ids[2]])->update(['sort_order' => 2]);

        Category::reorder([$ids[2], $ids[1]]);

        $this->assertSame(['A', 'C', 'B', 'D'], Category::orderBy('sort_order')->orderBy('id')->pluck('title')->all());
        $this->assertSame(4, Category::distinct()->count('sort_order'));
    }

    public function test_deleting_goes_to_the_trash_and_can_be_undone_with_everything_that_belongs_to_it(): void
    {
        $unit = Make::unit('one', '192.0.2.0/24');
        $editor = Make::editor($unit);
        $link = Make::link([$unit]);
        $link->units()->updateExistingPivot($unit->id, ['note' => 'Ours']);
        $badge = Make::badge($link, [$unit]);
        $before = $this->snapshot();

        foreach ([$badge, $link, $unit, $editor] as $record) {
            $record->delete();
            $this->assertSoftDeleted($record);
            $record->restore();
        }

        $link->delete();
        $unit->delete();
        $unit->restore();
        $link->restore();

        $this->assertEquals($before, $this->snapshot());
    }

    public function test_unit_with_content_cannot_be_deleted_for_good(): void
    {
        $unit = Make::unit('one', '192.0.2.0/24');
        $editor = Make::editor($unit);
        $link = Make::link([$unit]);
        Make::content(QuickLink::class, [$unit], ['label' => 'Mail', 'url' => 'https://example.com']);

        $message = $this->assertRefused(fn () => $unit->forceDelete())->getMessage();
        $this->assertStringContainsString('(Links: 1, Quick links: 1)', $message, 'It names what has to be moved.');
        QuickLink::query()->sole()->forceDelete();
        $this->assertNotNull($unit->fresh());
        $this->assertSame(1, $unit->networks()->count());

        $link->units()->detach($unit);
        $unit->forceDelete();
        $this->assertSame([0, 0, []], [Unit::withTrashed()->count(), UnitNetwork::count(), $editor->unitIds()]);
    }

    public function test_saving_without_a_change_changes_nothing(): void
    {
        [$one, $two] = [Make::unit('one'), Make::unit('two')];
        $link = Make::link([$one, $two], ['note' => 'Common']);
        $link->units()->updateExistingPivot($one->id, ['url' => 'https://one.example.com']);
        $link->units()->updateExistingPivot($two->id, ['note' => 'Two']);
        $before = $this->snapshot();
        $logs = DB::table('audit_logs')->count();

        $link = $link->fresh();
        $link->fill($link->attributesToArray())->save();
        $link->units()->sync([$one->id, $two->id]);

        $this->assertEquals($before, $this->snapshot());
        $this->assertSame($logs, DB::table('audit_logs')->count());
    }

    public function test_link_is_visible_in_its_own_units_or_everywhere(): void
    {
        [$one, $two] = [Make::unit('one'), Make::unit('two')];
        Make::link([], ['name' => 'Everywhere']);
        Make::link([$one], ['name' => 'Only in one']);
        Link::create(['category_id' => Make::category()->id, 'name' => 'Nowhere']);

        $this->assertSame(['Everywhere', 'Only in one'], Link::visibleIn($one)->pluck('name')->all());
        $this->assertSame(['Everywhere'], Link::visibleIn($two)->pluck('name')->all());
    }

    public function test_settings_accept_only_sensible_values(): void
    {
        foreach ([['primary_color' => 'red;}</style>'], ['columns' => 0], ['columns' => 6], ['locale' => 'xx'], ['locale' => '../hu'], ['title' => '']] as $wrong) {
            $this->assertRefused(fn () => Setting::current()->update($wrong), json_encode($wrong));
        }

        Setting::current()->update(['primary_color' => '#123ABC', 'columns' => 5, 'locale' => 'hu', 'color_scheme' => 'dark']);
        $this->assertSame(5, Setting::current()->columns);
        $this->assertRefused(fn () => Make::category()->update(['column' => 6]));
        $this->assertRefused(fn () => Make::category()->update(['icon' => 'x" onclick="']));
    }

    public function test_times_are_stored_in_utc(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-07-01 00:30:00', 'Europe/Budapest'));
        $category = Make::category();

        $this->assertSame('2027-06-30 22:30:00', DB::table('categories')->where('id', $category->id)->value('created_at'));
        $this->assertSame('2027-06-30 22:30:00', DB::table('audit_logs')->latest('id')->value('created_at'));
    }

    /**
     * Every row of every content table, except for the time of the last change.
     */
    private function snapshot(): array
    {
        return collect(['units', 'unit_networks', 'user_unit', 'categories', 'links', 'link_unit', 'badges', 'badge_unit', 'users'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => array_diff_key((array) $row, ['updated_at' => 1]))->all()])
            ->all();
    }
}
