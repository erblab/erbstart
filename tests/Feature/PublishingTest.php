<?php

namespace Tests\Feature;

use App\Filament\Resources\Links\LinkResource;
use App\Models\Link;
use App\Models\Message;
use App\Models\Setting;
use App\Models\Unit;
use App\StartPage\Front;
use App\StartPage\PageStore;
use App\StartPage\Publisher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FaultyStore;
use Tests\Support\Make;
use Tests\Support\Screens;
use Tests\TestCase;

/**
 * When the ready-made pages are made, and what happens if that goes wrong.
 */
class PublishingTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_kind_of_change_reaches_the_page_at_once(): void
    {
        $unit = Make::unit('one');
        $link = Make::link([$unit], ['name' => 'Wiki']);
        $this->assertOnPage('Wiki');

        $link->update(['name' => 'Handbook']);
        $this->assertOnPage('Handbook');
        $link->assignments()->first()->update(['note' => 'Own note']);
        $this->assertOnPage('Own note');
        $badge = Make::badge($link, [], ['label' => 'Small one']);
        $this->assertOnPage('Small one');
        $badge->delete();
        $this->assertNotOnPage('Small one');
        $link->delete();
        $this->assertNotOnPage('Handbook');
        $link->restore();
        $this->assertOnPage('Handbook');
        $link->units()->detach($unit);
        $this->assertNotOnPage('Handbook');
        Setting::current()->update(['title' => 'New title']);
        $this->assertOnPage('New title');
        $unit->update(['slug' => 'other']);
        $this->assertSame(['other'], $this->store()->current()['units']);
        $unit->networks()->create(['cidr' => '198.18.2.0/24']);
        $this->assertSame([['198.18.2.0/24', 'other']], $this->store()->current()['networks']);
    }

    public function test_many_changes_in_one_transaction_are_published_once_and_only_after_the_commit(): void
    {
        Make::unit('one');
        $before = $this->store()->current()['release'];

        DB::transaction(function () use ($before): void {
            Make::link([], ['name' => 'First']);
            Make::link([], ['name' => 'Second']);
            $this->assertSame($before, $this->store()->current()['release'], 'Not in the database yet, so visitors must not see it either.');
        });
        $this->assertOnPage('First');
        $this->assertOnPage('Second');
        $this->assertCount(2, glob("{$this->pages}/releases/*"), 'One for the unit, and one for the two links together.');

        try {
            DB::transaction(function (): void {
                Make::link([], ['name' => 'Withdrawn']);
                throw new \LogicException;
            });
        } catch (\LogicException) {
        }
        $this->assertNotOnPage('Withdrawn');

        Make::link([], ['name' => 'After the rollback']);
        $this->assertOnPage('After the rollback');
        $this->assertNotOnPage('Withdrawn');
    }

    public function test_map_lists_the_narrower_networks_first_and_none_of_a_unit_in_the_trash(): void
    {
        Make::unit('wide', '198.18.0.0/16', '2001:db8::/32');
        Make::unit('narrow', '198.18.2.0/24', '2001:db8:1::/48');
        $deleted = Make::unit('deleted', '198.18.2.128/25');
        $deleted->delete();

        $this->assertSame([['2001:db8:1::/48', 'narrow'], ['2001:db8::/32', 'wide'], ['198.18.2.0/24', 'narrow'], ['198.18.0.0/16', 'wide']], $this->store()->current()['networks']);
        $deleted->restore();
        $this->assertContains(['198.18.2.128/25', 'deleted'], $this->store()->current()['networks']);
    }

    public function test_users_and_unchanged_records_cause_no_publishing(): void
    {
        $unit = Make::unit('one');
        $link = Make::link();
        $before = $this->store()->current()['release'];

        Make::editor($unit)->update(['name' => 'Other']);
        Make::admin();
        $link->save();
        $link->update(['name' => $link->name]);

        $this->assertSame($before, $this->store()->current()['release']);
    }

    /**
     * Whichever file the disk gets full at, visitors keep the previous page, and who saved is told.
     */
    #[DataProvider('disks')]
    public function test_full_disk_and_cut_off_file_leave_the_previous_page(int $room, bool $lies): void
    {
        $store = $this->faultyStore();
        Make::unit('one');
        Make::link([], ['name' => 'Good old']);
        $before = $this->store()->current();
        $folders = glob("{$this->pages}/releases/*");
        $html = $this->html();
        $this->assertNull($this->notification()[0]);

        [$store->room, $store->lies] = [$room, $lies];
        $link = Link::sole();
        $link->update(['name' => 'Brand new']);

        $this->assertSame('Brand new', $link->fresh()->name, 'The data itself is saved.');
        $this->assertSame($before, $this->store()->current());
        $this->assertSame($html, $this->html());
        $this->assertSame($folders, glob("{$this->pages}/releases/*"), 'The half-finished folder is gone.');
        $this->assertWarned('log file');

        $store->room = PHP_INT_MAX;
        app(Publisher::class)->refresh();
        $this->assertOnPage('Brand new');
        $this->assertNull($this->store()->pendingSince());
    }

    public static function disks(): array
    {
        return [
            'nothing fits' => [0, false],
            'the list of the units does not fit' => [100, false],
            'the second page does not fit' => [4000, false],
            'nothing fits, and the disk says nothing' => [0, true],
            'a page is cut off, and the disk says nothing' => [4000, true],
        ];
    }

    public function test_folder_that_cannot_be_written_only_causes_a_warning(): void
    {
        file_put_contents($this->pages, 'a file in the place of the folder');
        Make::unit('one');

        $this->assertSame('one', Unit::sole()->slug);
        $this->assertWarned('log file');
        unlink($this->pages);
    }

    public function test_faulty_data_leaves_the_previous_page_and_names_the_item(): void
    {
        Make::unit('one');
        $link = Make::link([], ['name' => 'Good old']);
        $html = $this->html();
        DB::table('links')->update(['help_url' => 'javascript:alert(1)', 'name' => '<b>Broken</b>']);

        $link->fresh()->category->update(['title' => 'Other title']);

        $this->assertSame($html, $this->html());
        [, $text, $raw] = $this->assertWarned('has an address that cannot be put on the page');
        $this->assertStringContainsString('<b>Broken</b>', $text);
        $this->assertStringNotContainsString('<b>', $raw, 'Data in the message is only text.');
    }

    public function test_the_user_sees_the_warning_on_the_screen_and_no_inner_detail(): void
    {
        $store = $this->faultyStore();
        Make::unit('one');
        $link = Make::link();
        $this->actingAs(Make::admin());
        $store->room = 0;

        Screens::edit(Screens::open(LinkResource::class), $link)->fillForm(['name' => 'Changed'])->callMountedAction();

        $this->assertSame('Changed', $link->fresh()->name);
        [, $text] = $this->assertWarned('Visitors still see the previous page');
        $this->assertStringNotContainsString($this->pages, $text);
        $this->assertStringNotContainsString('space', $text);
    }

    public function test_failed_publishing_leaves_a_mark_for_the_next_visitor(): void
    {
        $store = $this->faultyStore();
        Make::unit('one');
        $this->assertNull($this->store()->pendingSince());

        $store->room = 0;
        Make::link();
        $this->assertEqualsWithDelta(time(), $this->store()->pendingSince(), 5);
    }

    public function test_visitor_does_not_wait_for_another_publishing(): void
    {
        Make::unit('one');
        $before = $this->store()->current()['release'];
        $lock = $this->store()->lock(wait: true);

        app(Publisher::class)->refresh();
        $this->assertSame($before, $this->store()->current()['release']);

        fclose($lock);
        app(Publisher::class)->refresh();
        $this->assertNotSame($before, $this->store()->current()['release']);
    }

    public function test_replaced_releases_stay_for_a_minute_for_those_who_are_reading_them(): void
    {
        Make::unit('one');
        $first = $this->store()->current()['release'];
        Make::link();
        $this->assertNotNull($this->store()->page($first, 'one'));

        touch("{$this->pages}/releases/{$first}", time() - 61);
        Make::link();
        $this->assertNull($this->store()->page($first, 'one'));
        $this->assertDirectoryDoesNotExist("{$this->pages}/releases/{$first}");
        $this->assertCount(4, glob("{$this->pages}/releases/*"));
    }

    public function test_old_releases_make_room_even_if_the_new_one_does_not_fit(): void
    {
        $store = $this->faultyStore();
        Make::unit('one');
        $first = $this->store()->current()['release'];
        Make::link([], ['name' => 'Good old']);
        touch("{$this->pages}/releases/{$first}", time() - 61);
        touch("{$this->pages}/releases/{$this->store()->current()['release']}", time() - 61);

        $store->room = 0;
        Make::link();
        $this->assertDirectoryDoesNotExist("{$this->pages}/releases/{$first}");
        $this->assertOnPage('Good old');
    }

    public function test_message_appears_and_disappears_at_local_midnight(): void
    {
        foreach ([['2027-01-10', '2027-01-09 23:00:00', '2027-01-10 23:00:00'], ['2027-03-28', '2027-03-27 23:00:00', '2027-03-28 22:00:00'], ['2027-10-31', '2027-10-30 22:00:00', '2027-10-31 23:00:00']] as [$day, $start, $end]) {
            $at = fn (string $time, int $seconds = 0) => $this->travelTo(CarbonImmutable::parse($time, 'UTC')->addSeconds($seconds));
            $at($start, -1);
            Unit::query()->first() ?? Make::unit('one');
            $message = Make::content(Message::class, [], ['title' => "Only on {$day}", 'starts_on' => $day, 'ends_on' => $day]);

            foreach ([[$start, -1, false], [$start, 0, true], [$end, -1, true], [$end, 0, false]] as [$time, $seconds, $visible]) {
                $at($time, $seconds);
                $due = (new Front($this->store(), ['REQUEST_URI' => '/'], [], [], null, Front::settings(base_path()), now()->getTimestamp()))->needsPublishing();
                $this->assertSame($seconds === 0, $due, "{$day}: only the midnight itself is a reason for a new page.");
                $due && app(Publisher::class)->refresh();
                $this->assertSame($visible, str_contains($this->html(), $message->title), "{$day}: {$time} {$seconds}");
            }
        }
    }

    /**
     * The local time is Europe/Budapest: UTC+1 in winter, UTC+2 in summer.
     */
    #[DataProvider('changes')]
    public function test_next_change_is_the_next_local_midnight_that_matters(string $now, array $messages, ?string $expected): void
    {
        $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
        Make::unit('one');

        foreach ($messages as [$from, $to, $isActive]) {
            Message::create(['title' => 'x', 'is_shared' => true, 'starts_on' => $from, 'ends_on' => $to, 'is_active' => $isActive]);
        }

        $this->assertSame($expected, ($at = $this->store()->current()['refresh_at']) === null ? null : gmdate('Y-m-d H:i:s', $at));
    }

    public static function changes(): array
    {
        return [
            'no message' => ['2027-01-05 12:00:00', [], null],
            'without days' => ['2027-01-05 12:00:00', [[null, null, true]], null],
            'starts later' => ['2027-01-05 12:00:00', [['2027-01-10', '2027-01-12', true]], '2027-01-09 23:00:00'],
            'is on, and ends' => ['2027-01-10 12:00:00', [['2027-01-10', '2027-01-12', true]], '2027-01-12 23:00:00'],
            'last second before the start' => ['2027-01-09 22:59:59', [['2027-01-10', null, true]], '2027-01-09 23:00:00'],
            'at the very start' => ['2027-01-09 23:00:00', [['2027-01-10', null, true]], null],
            'over' => ['2027-01-13 12:00:00', [['2027-01-10', '2027-01-12', true]], null],
            'switched off' => ['2027-01-05 12:00:00', [['2027-01-10', '2027-01-12', false]], null],
            'the nearest of several' => ['2027-01-05 12:00:00', [['2027-02-01', null, true], [null, '2027-01-20', true], ['2027-01-15', '2027-01-16', true]], '2027-01-14 23:00:00'],
            'day of the spring clock change' => ['2027-03-28 12:00:00', [['2027-03-28', '2027-03-28', true]], '2027-03-28 22:00:00'],
            'day of the autumn clock change' => ['2027-10-31 12:00:00', [['2027-10-31', '2027-10-31', true]], '2027-10-31 23:00:00'],
            'starts on the day of the spring clock change' => ['2027-03-20 12:00:00', [['2027-03-28', null, true]], '2027-03-27 23:00:00'],
            'starts on the day after the autumn clock change' => ['2027-10-20 12:00:00', [['2027-11-01', null, true]], '2027-10-31 23:00:00'],
        ];
    }

    public function test_command_publishes_again_and_tells_about_a_failure(): void
    {
        $store = $this->faultyStore();
        Make::unit('one');
        $before = $this->store()->current()['release'];

        $this->artisan('erbstart:publish')->expectsOutput('Done.')->assertSuccessful();
        $this->assertNotSame($before, $this->store()->current()['release']);

        $store->room = 0;
        $this->artisan('erbstart:publish')->expectsOutputToContain('visitors still see the previous one')->assertFailed();
    }

    private function faultyStore(): FaultyStore
    {
        $store = new FaultyStore($this->pages);
        $this->app->instance(PageStore::class, $store);

        return $store;
    }

    private function store(): PageStore
    {
        return new PageStore($this->pages);
    }

    private function html(): string
    {
        $map = $this->store()->current();

        return (string) $this->store()->page($map['release'], $map['units'][0]);
    }

    private function assertOnPage(string $text): void
    {
        $this->assertStringContainsString($text, $this->html());
    }

    private function assertNotOnPage(string $text): void
    {
        $this->assertStringNotContainsString($text, $this->html());
    }

    /**
     * @return array{?string, string, string}
     */
    private function assertWarned(string $reason): array
    {
        $notification = $this->notification();
        $this->assertSame('Saved, but the start page could not be updated', $notification[0]);
        $this->assertStringContainsString($reason, $notification[1]);

        return $notification;
    }
}
