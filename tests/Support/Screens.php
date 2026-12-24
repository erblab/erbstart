<?php

namespace Tests\Support;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\FooterLinks\FooterLinkResource;
use App\Filament\Resources\Links\LinkResource;
use App\Filament\Resources\Messages\MessageResource;
use App\Filament\Resources\QuickLinks\QuickLinkResource;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Support\EditorResource;
use App\Models\AuditLog;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Working with the screens of the editor like a user does.
 */
class Screens
{
    /** @var list<class-string<EditorResource>> */
    public const RESOURCES = [LinkResource::class, CategoryResource::class, QuickLinkResource::class, MessageResource::class, FooterLinkResource::class, UnitResource::class];

    /**
     * @param  class-string<EditorResource>  $resource
     */
    public static function open(string $resource): Testable
    {
        return Livewire::test($resource::getPages()['index']->getPage());
    }

    /**
     * @param  class-string<EditorResource>  $resource
     * @param  array<string, mixed>  $data
     */
    public static function create(string $resource, array $data): Model
    {
        self::open($resource)->mountAction(CreateAction::class)->fillForm($data)->callMountedAction()->assertHasNoFormErrors()->assertActionNotMounted();

        return $resource::getModel()::query()->latest('id')->firstOrFail();
    }

    /**
     * Opens the panel of the record, and changes nothing yet.
     */
    public static function edit(Testable $page, Model $record, string $action = EditAction::class): Testable
    {
        return $page->mountAction(TestAction::make($action)->table($record));
    }

    /**
     * Saves the open panel, and it has to close.
     */
    public static function save(Testable $page): Testable
    {
        return $page->callMountedAction()->assertHasNoFormErrors()->assertActionNotMounted();
    }

    /**
     * Turns the ordering on and drags the records into the given order.
     *
     * @param  list<Model>  $records
     */
    public static function drag(Testable $page, array $records): Testable
    {
        $page->instance()->isTableReordering ?: $page->call('toggleTableReordering');

        return $page->call('reorderTable', array_map(fn (Model $record): string => (string) $record->getKey(), $records));
    }

    /**
     * Every row of every table with content, and the number of log entries.
     *
     * @return array<string, mixed>
     */
    public static function everything(): array
    {
        $tables = ['units', 'unit_networks', 'user_unit', 'categories', 'links', 'link_unit', 'badges', 'badge_unit', 'quick_links', 'quick_link_unit', 'footer_links', 'footer_link_unit', 'messages', 'message_unit', 'settings', 'users'];

        return collect($tables)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all()])->all() + ['log' => AuditLog::count()];
    }
}
