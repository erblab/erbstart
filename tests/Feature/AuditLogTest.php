<?php

namespace Tests\Feature;

use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use App\Models\Link;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Support\Make;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_change_is_logged_with_who_when_and_the_values_before_and_after(): void
    {
        [$one, $two] = [Make::unit('one'), Make::unit('two')];
        [$tools, $news] = [Make::category('Tools'), Make::category('News')];
        $admin = Make::admin(['name' => 'Sample Admin', 'username' => 'sample.admin']);
        $this->actingAs($admin);
        $from = AuditLog::max('id');

        $link = Link::create(['category_id' => $tools->id, 'name' => 'Wiki']);
        $link->units()->attach($one);
        $link->update(['name' => 'Handbook', 'category_id' => $news->id, 'is_highlighted' => true]);
        $link->units()->updateExistingPivot($one->id, ['url' => 'https://one.example.com']);
        $link->units()->sync([$two->id]);
        $link->delete();
        $link->restore();
        $link->forceDelete();

        $logs = AuditLog::where('id', '>', $from)->orderBy('id')->get();
        $this->assertSame([
            ['created', 'links', 'Wiki', ['Highlighted: no', 'Shared by every unit: no', 'Category: Tools', 'Name: Wiki', 'Order: 1']],
            ['created', 'link_unit', 'Wiki – Unit one', ['Unit: Unit one', 'Link: Wiki']],
            ['updated', 'links', 'Handbook', ['Highlighted: no → yes', 'Category: Tools → News', 'Name: Wiki → Handbook']],
            ['updated', 'link_unit', 'Handbook – Unit one', ['Address: (empty) → https://one.example.com']],
            ['force_deleted', 'link_unit', 'Handbook – Unit one', ['Link: Handbook', 'Unit: Unit one', 'Address: https://one.example.com']],
            ['created', 'link_unit', 'Handbook – Unit two', ['Unit: Unit two', 'Link: Handbook']],
            ['deleted', 'links', 'Handbook', []],
            ['restored', 'links', 'Handbook', []],
            ['force_deleted', 'link_unit', 'Handbook – Unit two', ['Link: Handbook', 'Unit: Unit two']],
            ['force_deleted', 'links', 'Handbook', ['Highlighted: yes', 'Shared by every unit: no', 'Category: News', 'Name: Handbook', 'Order: 1']],
        ], $logs->map(fn (AuditLog $log): array => [$log->event, $log->subject_type, $log->subject_label, $log->changeLines()])->all());

        foreach ($logs as $log) {
            $this->assertSame([$admin->id, 'Sample Admin (sample.admin)', 'web'], [$log->user_id, $log->user_name, $log->source]);
        }
    }

    /**
     * What a command did has nobody's name, only that of the command, in the language of the screens. Entries of earlier
     * versions are written a little differently.
     */
    public function test_change_made_by_a_command_is_told_in_the_language_of_the_screens(): void
    {
        $by = fn (string $source): string => (new AuditLog(['source' => $source]))->who();
        $this->assertSame(['Command: erbstart:admin', 'Command: erbstart:admin', 'Browser'], [$by('command:erbstart:admin'), $by('command: erbstart:admin'), $by('web')]);
        $this->assertSame('Sample Admin', (new AuditLog(['source' => 'web', 'user_name' => 'Sample Admin']))->who());

        $link = Make::link();
        $link->delete();
        AuditLog::create(['event' => 'deleted', 'source' => 'command: tinker', 'subject_type' => 'links', 'subject_id' => $link->id, 'subject_label' => 'x']);
        $this->actingAs(Make::admin(['locale' => 'hu']));

        foreach (['log', 'trash'] as $page) {
            $this->get("/admin/{$page}")->assertOk()->assertSee('Parancs: tinker')->assertDontSee('command:');
        }
    }

    public function test_reordering_is_logged(): void
    {
        [$one, $two] = [Make::category('One'), Make::category('Two')];
        $from = AuditLog::max('id');

        $one::reorder([$two->id, $one->id]);

        $this->assertSame([['Two', ['Order: 2 → 1']], ['One', ['Order: 1 → 2']]],
            AuditLog::where('id', '>', $from)->orderBy('id')->get()->map(fn (AuditLog $log): array => [$log->subject_label, $log->changeLines()])->all());
    }

    public function test_password_never_gets_into_the_log(): void
    {
        $user = User::create(['name' => 'x', 'username' => 'x', 'password' => 'seven purple teapots']);
        $user->update(['password' => 'eight yellow kettles', 'name' => 'y']);
        $user->forceDelete();

        $log = DB::table('audit_logs')->get()->toJson();
        foreach (['teapots', 'kettles', '$2y$', 'remember_token'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        $this->assertContains('Password: changed (secret)', AuditLog::where('event', 'updated')->sole()->changeLines());
    }

    public function test_refused_change_leaves_no_trace_of_success(): void
    {
        $unit = Make::unit('one');
        $link = Make::link();
        $this->actingAs(Make::editor($unit));
        $before = AuditLog::count();

        $this->assertForbiddenToUser(fn () => $link->update(['name' => 'x']));
        $this->assertForbiddenToUser(fn () => $link->fresh()->delete());
        auth()->forgetUser();
        $this->assertRefused(fn () => $link->fresh()->update(['url' => 'javascript:alert(1)']));
        $this->assertRefused(fn () => $link->category->delete());

        $this->assertSame($before, AuditLog::count());
    }

    public function test_log_cannot_be_rewritten(): void
    {
        Make::category();

        foreach ([
            fn () => DB::table('audit_logs')->update(['user_name' => 'x']),
            fn () => DB::table('audit_logs')->delete(),
            fn () => DB::statement("INSERT OR REPLACE INTO audit_logs (id, created_at, event, source) VALUES (1, '2027-01-01', 'x', 'x')"),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The log was rewritten.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('The log cannot be', $exception->getMessage());
            }
        }

        $this->actingAs(Make::admin());
        foreach (['create', 'update', 'delete', 'forceDelete'] as $ability) {
            $this->assertFalse(Gate::allows($ability, AuditLog::first()), $ability);
        }
    }

    public function test_only_the_admin_reads_the_log(): void
    {
        $link = Make::link([], ['name' => 'Logged link']);
        [$editor, $admin] = [Make::editor(), Make::admin()];

        $this->actingAs($editor)->get('/admin/log')->assertForbidden();
        $this->actingAs($admin)->get('/admin/log')->assertOk()->assertSee('Logged link');

        Livewire::test(ListAuditLogs::class)->filterTable('subject_type', 'links')
            ->assertCanSeeTableRecords(AuditLog::where('subject_type', 'links')->get())
            ->assertCanNotSeeTableRecords(AuditLog::where('subject_type', 'categories')->get());
    }

    public function test_time_is_shown_in_the_local_zone_and_tells_the_two_equal_hours_apart(): void
    {
        $time = fn (string $utc): string => (new AuditLog)->forceFill(['created_at' => $utc])->localTime();

        $this->assertSame('10/31/2027 2:30:00 AM CEST', $time('2027-10-31 00:30:00'));
        $this->assertSame('10/31/2027 2:30:00 AM CET', $time('2027-10-31 01:30:00'));
    }
}
