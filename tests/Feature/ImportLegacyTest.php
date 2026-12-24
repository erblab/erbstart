<?php

namespace Tests\Feature;

use App\Import\LegacyImport;
use App\Import\LegacyReport;
use App\Models\AuditLog;
use App\Models\Badge;
use App\Models\Category;
use App\Models\FooterLink;
use App\Models\Link;
use App\Models\Message;
use App\Models\QuickLink;
use App\Models\Setting;
use App\Models\Unit;
use Database\Samples\LegacySample;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Make;
use Tests\TestCase;

class ImportLegacyTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);
        parent::tearDown();
    }

    public function test_trial_run_writes_nothing_but_reports_the_counts(): void
    {
        $before = $this->database();

        foreach ([LegacySample::good(), LegacySample::faulty()] as $data) {
            [$status, $output] = $this->import($data);
            $this->assertSame(0, $status);
            $this->assertStringContainsString('nothing was saved', $output);
            $this->assertEquals($before, $this->database());
        }

        [, $output] = $this->import(LegacySample::good());
        foreach (['Units' => 3, 'Networks' => 3, 'Messages' => 2, 'Quick links' => 3, 'Categories' => 3, 'Links' => 7, 'Badges' => 4, 'Footer links' => 2] as $what => $count) {
            $this->assertMatchesRegularExpression("/\\| {$what} +\\| {$count} +\\| {$count} +\\| 0 +\\|/", $output);
        }
    }

    public function test_every_row_arrives_with_its_values(): void
    {
        [$status] = $this->import(LegacySample::good(), ['--save' => true]);
        $this->assertSame(0, $status);

        $this->assertSame([3, 3, 7, 4, 3, 2, 2], [Unit::count(), Category::count(), Link::count(), Badge::count(), QuickLink::count(), FooterLink::count(), Message::count()]);

        [$red, $blue, $green] = [Unit::firstWhere('slug', 'rw'), Unit::firstWhere('slug', 'bw'), Unit::firstWhere('slug', 'green')];
        $this->assertSame(['192.0.2.0/24', '198.51.100.0/24'], $red->networks()->orderBy('cidr')->pluck('cidr')->all());
        $this->assertSame(['203.0.113.0/24'], $blue->networks()->pluck('cidr')->all());
        $this->assertSame(['Red workshop', 'RW', true], [$red->name, $red->short_name, $red->download_enabled]);
        $this->assertSame([['Daily', 'sun', 1], ['Árvíztűrő tools', 'wrench-adjustable', 2], ['Other', null, 3]], Category::orderBy('sort_order')->get()->map(fn (Category $c): array => [$c->title, $c->icon, $c->column])->all());

        // Different addresses and notes by unit; whoever has none gets what the old program showed.
        $timesheet = Link::firstWhere('name', 'Timesheet');
        $this->assertSame(['https://time.example.com/red', 'https://time.example.com/blue', 'https://time.example.com/red'], [$timesheet->urlFor($red), $timesheet->urlFor($blue), $timesheet->urlFor($green)]);
        $canteen = Link::firstWhere('name', 'Canteen');
        $this->assertSame(['Second floor', "Ground floor\nNext to the gate", 'Order before ten'], [$canteen->noteFor($red), $canteen->noteFor($blue), $canteen->noteFor($green)]);

        $helpdesk = Link::firstWhere('name', 'Helpdesk');
        $this->assertSame([null, 'mailto:helpdesk@example.com', 'Extension 555', true, true], [$helpdesk->url, $helpdesk->help_url, $helpdesk->note, $helpdesk->is_highlighted, $helpdesk->is_shared]);

        $names = fn (Unit $unit): array => Link::visibleIn($unit)->orderBy('sort_order')->pluck('name')->all();
        $this->assertSame(['Timesheet', 'Canteen', 'Helpdesk', 'Drawings', 'Weather'], $names($red));
        $this->assertSame(['Timesheet', 'Canteen', 'Helpdesk', 'Stock', 'Weather'], $names($blue));
        $this->assertSame(['Timesheet', 'Canteen', 'Helpdesk', 'Stock', 'Weather', 'Watering'], $names($green));
        $this->assertSame(['Menu', 'Allergens'], $canteen->badges()->visibleIn($blue)->pluck('label')->all());
        $this->assertSame(['Mail', 'Phone book'], QuickLink::visibleIn($blue)->pluck('label')->all());

        $message = Message::firstWhere('title', 'Inventory');
        $this->assertSame(['critical', '2027-01-10', '2027-01-12', true, false], [$message->severity->value, $message->starts_on, $message->ends_on, $message->is_active, $message->is_shared]);
        $this->assertSame(['Sample start', '#225588', 3, 'en'], [Setting::current()->title, Setting::current()->primary_color, Setting::current()->columns, Setting::current()->locale]);
        $this->assertSame(7, AuditLog::where('subject_type', 'links')->where('event', 'created')->count());
    }

    public function test_faulty_rows_are_named_by_code_and_place(): void
    {
        [$report, $saved] = (new LegacyImport(LegacySample::faulty()))->run(save: true);

        $this->assertFalse($saved);
        $this->assertSame([
            'units[3].ipPrefixes[1]: network-taken', 'units[3].ipPrefixes[2]: bad-network', 'units[3].ipPrefixes[3]: bad-network', 'units[4]: unit-code-taken',
            'messages[3]: refused', 'pinned[4]: bad-address',
            'categories[1].links[4]: missing-name', 'categories[1].links[5]: bad-address', 'categories[1].links[5].badges[1]: parent-skipped', 'categories[1].links[6]: bad-address',
            'categories[2].links[2].badges[2]: bad-structure', 'categories[2].links[3]: unknown-unit', 'categories[2].links[4]: unknown-unit',
            'categories[4]: missing-name', 'categories[4].links[1]: parent-skipped', 'footer.links[3]: bad-address',
        ], array_map(fn (array $row): string => "{$row['place']}: {$row['code']}", $report->problems));
        $this->assertSame([['place' => 'categories[2].links[5]', 'code' => 'no-unit']], $report->remarks);

        foreach ($report->counts as $table => $count) {
            $this->assertSame($count['found'], $count['imported'] + $count['skipped'], $table);
        }

        foreach ([...$report->problems, ...$report->remarks] as $row) {
            $this->assertNotSame($row['code'], LegacyReport::explain($row['code']));
        }
    }

    public function test_faulty_file_is_only_saved_when_that_is_accepted(): void
    {
        $before = $this->database();
        [$status, $output] = $this->import(LegacySample::faulty(), ['--save' => true]);
        $this->assertSame(1, $status);
        $this->assertStringContainsString('Nothing was saved', $output);
        $this->assertEquals($before, $this->database());

        [$status] = $this->import(LegacySample::faulty(), ['--save' => true, '--skip-faulty' => true]);
        $this->assertSame(0, $status);
        $this->assertSame([3, 3, 8, 4, 3, 2, 2], [Unit::count(), Category::count(), Link::count(), Badge::count(), QuickLink::count(), FooterLink::count(), Message::count()]);
    }

    public function test_fields_without_a_place_are_counted(): void
    {
        [$report] = (new LegacyImport(LegacySample::good()))->run(save: false);

        $this->assertEquals(['units.contacts' => 2, 'units.facebook' => 1, 'units.mainPage' => 1, 'settings.branding.subtitle' => 1, 'settings.theme.headerGradient' => 1, 'settings.layout.mode' => 1], $report->leftOut);
    }

    public function test_output_holds_no_content_from_the_file(): void
    {
        [, $output] = $this->import(LegacySample::faulty());

        $data = LegacySample::faulty();
        array_walk_recursive($data, function (mixed $value) use ($output): void {
            if (is_string($value) && strlen($value) > 5 && ! in_array($value, ['Unknown address', 'Unknown unit'], true)) {
                $this->assertStringNotContainsString($value, $output);
            }
        });
    }

    public function test_only_an_empty_collection_is_filled_and_only_from_a_proper_file(): void
    {
        foreach (['', 'not json', '[]', '{"units": {}}', '"text"'] as $content) {
            [$status, $output] = $this->import($content);
            $this->assertSame(1, $status);
            $this->assertStringContainsString('cannot be read', $output);
        }

        $this->assertSame(1, Artisan::call('erbstart:import-legacy', ['file' => '/nothing/here.json']));

        Make::category()->delete();
        [$status, $output] = $this->import(LegacySample::good(), ['--save' => true]);
        $this->assertSame(1, $status);
        $this->assertStringContainsString('already content', $output);
        $this->assertSame(0, Link::count());
    }

    public function test_network_is_made_from_the_beginning_of_an_address(): void
    {
        foreach (['192.0.2' => '192.0.2.0/24', '192.0.2.' => '192.0.2.0/24', '198.18' => '198.18.0.0/16', '10' => '10.0.0.0/8', '192.0.2.7' => '192.0.2.7/32', '192.0.2.0/25' => '192.0.2.0/25', '2001:db8::/32' => '2001:db8::/32'] as $prefix => $network) {
            $this->assertSame($network, (string) LegacyImport::networkFromPrefix((string) $prefix));
        }

        foreach (['', '192.0.300', '192..2', 'x', '1.2.3.4.5', null, ['192.0.2']] as $wrong) {
            $this->assertNull(LegacyImport::networkFromPrefix($wrong), json_encode($wrong));
        }
    }

    public function test_sample_file_can_be_written_and_imported(): void
    {
        $file = $this->files[] = tempnam(sys_get_temp_dir(), 'legacy');
        $this->artisan('erbstart:sample-legacy', ['file' => $file])->assertFailed();
        unlink($file);
        $this->artisan('erbstart:sample-legacy', ['file' => $file])->assertSuccessful();

        $this->artisan('erbstart:import-legacy', ['file' => $file, '--save' => true])->assertSuccessful();
        $this->assertSame(7, Link::count());
    }

    /**
     * @param  array<string, mixed>|string  $content
     * @param  array<string, mixed>  $options
     * @return array{int, string}
     */
    private function import(array|string $content, array $options = []): array
    {
        $file = $this->files[] = tempnam(sys_get_temp_dir(), 'legacy');
        file_put_contents($file, is_string($content) ? $content : json_encode($content));

        return [Artisan::call('erbstart:import-legacy', ['file' => $file, ...$options]), Artisan::output()];
    }

    /**
     * @return array<string, mixed> every row of every table
     */
    private function database(): array
    {
        return collect([...Schema::getTableListing(schemaQualified: false), 'sqlite_sequence'])->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->get()->all()])->all();
    }
}
