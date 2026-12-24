<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\Backup;
use App\Support\Labels;
use App\Transfer\Loader;
use App\Transfer\LoadReport;
use App\Transfer\SavedFile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The content and the look into a file and back. Loading can only be asked for after a trial run of the very same file
 * and choice that has found no fault, and a full backup is made before it.
 *
 * @property-read Schema $saveForm
 * @property-read Schema $loadForm
 */
class SaveAndLoad extends Page
{
    protected static ?string $slug = 'save-and-load';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsUpDown;

    protected static ?int $navigationSort = 40;

    /** @var array<string, mixed> */
    public array $save = [];

    /** @var array<string, mixed> */
    public array $load = [];

    /**
     * What the trial run has found, and of what.
     *
     * @var ?array<string, mixed>
     */
    #[Locked]
    public ?array $report = null;

    #[Locked]
    public int $loaded = 0;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create', Setting::class) ?? false;
    }

    public static function getNavigationGroup(): string
    {
        return __('System');
    }

    public static function getNavigationLabel(): string
    {
        return __('Save and load');
    }

    public function getTitle(): string
    {
        return __('Save and load');
    }

    public function mount(): void
    {
        $this->saveForm->fill();
        $this->loadForm->fill();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 2])->components([
            Section::make(__('Save to a file'))->compact()->schema([
                Text::make(__('One file, to keep or to load into another installation. There are no users and no passwords in it, but the networks of the units are.')),
                EmbeddedSchema::make('saveForm'),
                Actions::make([$this->saveAction()]),
                Text::make(__('A full backup with the users and the log is made by a command: php artisan erbstart:backup')),
            ]),
            Section::make(__('Load from a file'))->compact()->schema([
                Text::make(__('First the program tries the file and tells what would change. A faulty file changes nothing.')),
                EmbeddedSchema::make('loadForm'),
                Actions::make([$this->checkAction(), $this->loadAction()]),
                View::make('filament.load-report')->viewData(fn (): array => ['report' => $this->report])->visible(fn (): bool => $this->report !== null),
            ]),
        ]);
    }

    public function saveForm(Schema $schema): Schema
    {
        return $schema->statePath('save')->components([self::parts()]);
    }

    public function loadForm(Schema $schema): Schema
    {
        $again = fn () => $this->report = null;

        return $schema->statePath('load')->components([
            FileUpload::make('file')->label(__('File'))->required()
                ->key(fn (): string => "file{$this->loaded}")
                ->storeFiles(false)->previewable(false)->live()->afterStateUpdated($again)
                // Browsers do not agree on what a JSON file is. What counts is the content, and that is checked anyway.
                ->maxSize(5120)
                ->validationMessages(['max' => __('This is not a file saved by this program.')]),
            self::parts()->live()->afterStateUpdated($again),
        ]);
    }

    private static function parts(): CheckboxList
    {
        return CheckboxList::make('parts')->label(__('What'))->required()
            ->options([SavedFile::CONTENT => __('Units, links, messages'), SavedFile::LOOK => __('Look with the logo')])
            ->default([SavedFile::CONTENT, SavedFile::LOOK]);
    }

    public function saveAction(): Action
    {
        return Action::make('save')->label(__('Save to a file'))->icon(Heroicon::OutlinedArrowDownTray)
            ->action(function (): StreamedResponse {
                $file = SavedFile::make($this->saveForm->getState()['parts']);
                AuditLog::record('saved_file', null);

                return response()->streamDownload(function () use ($file): void {
                    echo $file;
                }, 'erbstart-'.now(config('app.display_timezone'))->format('Y-m-d').'.json', ['Content-Type' => 'application/json']);
            });
    }

    public function checkAction(): Action
    {
        return Action::make('check')->label(__('Check the file'))->icon(Heroicon::OutlinedMagnifyingGlass)
            ->color(fn (): string => $this->canLoad() ? 'gray' : 'primary')
            // It has a transaction of its own, and that one has to be rolled back.
            ->databaseTransaction(false)
            ->action(function (Loader $loader): void {
                [$content, $parts] = $this->chosen();
                [$report] = $loader->run($content, $parts, save: false);
                $this->report = self::readable($report) + ['of' => self::mark($content, $parts)];
            });
    }

    public function loadAction(): Action
    {
        return Action::make('load')->label(__('Load it'))->icon(Heroicon::OutlinedArrowUpTray)->color('danger')
            ->visible(fn (): bool => $this->canLoad())
            ->requiresConfirmation()
            ->modalHeading(__('Load from a file'))
            ->modalDescription(fn (): string => ($this->report['counts'] ?? []) === []
                ? __('The look of the start page is replaced by the one in the file. A full backup is made before.')
                : __('Every unit, link and message is replaced by the ones in the file, and the trash is emptied. The users stay. A full backup is made before.'))
            ->modalSubmitActionLabel(__('Load it'))
            ->databaseTransaction(false)
            ->action(function (Loader $loader, Backup $backup): void {
                [$content, $parts] = $this->chosen();

                if (! $this->canLoad() || ($this->report['of'] ?? null) !== self::mark($content, $parts)) {
                    $this->report = null;
                    Notification::make()->warning()->title(__('Check the file first'))->send();

                    return;
                }

                try {
                    $file = $backup->make();
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->danger()->persistent()->title(__('Nothing was loaded, because the backup could not be made'))->body(__('The details are in the log file of the program.'))->send();

                    return;
                }

                [$report, $isSaved] = $loader->run($content, $parts, save: true);

                if (! $isSaved) {
                    $this->report = self::readable($report);
                    Notification::make()->danger()->title(__('Nothing was loaded'))->send();

                    return;
                }

                AuditLog::record('loaded_file', null);
                $this->uploaded()?->delete();
                $this->report = null;
                $this->loaded++;
                $this->loadForm->fill();
                Notification::make()->success()->persistent()->title(__('Loaded'))->body(e(__('The state before it is in the backup :file.', ['file' => basename($file)])))->send();
            });
    }

    private function canLoad(): bool
    {
        return $this->report !== null && $this->report['problems'] === [];
    }

    /**
     * @return array{string, list<string>} the content of the file, and the parts to load
     */
    private function chosen(): array
    {
        $parts = array_values($this->loadForm->getState()['parts']);

        return [(string) $this->uploaded()?->get(), $parts];
    }

    private function uploaded(): ?TemporaryUploadedFile
    {
        $file = Arr::first(Arr::wrap($this->load['file'] ?? null));

        return $file instanceof TemporaryUploadedFile ? $file : null;
    }

    /**
     * @param  list<string>  $parts
     */
    private static function mark(string $content, array $parts): string
    {
        return hash('sha256', implode(',', $parts)."\n".$content);
    }

    /**
     * @return array<string, mixed>
     */
    private static function readable(LoadReport $report): array
    {
        $short = fn (array $rows): array => array_map(fn (array $row): array => array_map(fn (string $text): string => Str::limit($text, 300), $row), $rows);

        return [
            'counts' => Arr::mapWithKeys($report->counts, fn (array $count, string $table): array => [Labels::table($table) => $count]),
            'problems' => $short($report->problems),
            'more' => $report->moreProblems,
            'remarks' => $short(array_slice($report->remarks, 0, 50)),
            'look' => $report->hasLook,
        ];
    }
}
