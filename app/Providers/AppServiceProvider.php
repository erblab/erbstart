<?php

namespace App\Providers;

use App\Exceptions\RuleViolation;
use App\Filament\Support\EditLock;
use App\Models\AuditLog;
use App\Models\User;
use App\StartPage\PageStore;
use App\StartPage\Publisher;
use App\Support\Backup;
use App\Support\Languages;
use App\Support\LoginThrottle;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use Throwable;

use function Livewire\on;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PageStore::class, fn (): PageStore => new PageStore(config('erbstart.pages')));
        $this->app->bind(Backup::class, fn (): Backup => new Backup(config('erbstart.backups') ?? dirname((string) config('database.connections.sqlite.database')).'/backups'));
        // One for the whole request: it counts the changes, so that many of them are published together.
        $this->app->singleton(Publisher::class);
    }

    public function boot(): void
    {
        FilamentTimezone::set(config('app.display_timezone'));
        app('translator')->addJsonPath(config('erbstart.languages'));
        app()->setLocale(Languages::ofInstallation());

        $this->logLogins();
        $this->showRuleViolations();
        $this->keepDatabasePrivate();

        // Every edit window notices when someone else has changed the record in the meantime.
        EditAction::configureUsing(fn (EditAction $action) => EditLock::protect($action));

        // A cell that opens the item is a button. Where there is nothing in it, a screen reader still has to say something.
        TextColumn::configureUsing(fn (TextColumn $column) => $column->placeholder(fn (): HtmlString => new HtmlString('<span class="fi-sr-only">'.e(__('(empty)')).'</span>')));

        // A copied value often brings a space along. A password stays exactly as typed.
        TextInput::configureUsing(fn (TextInput $input) => $input->trim(fn (TextInput $component): bool => ! $component->isPassword()));
    }

    private function logLogins(): void
    {
        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                LoginThrottle::succeeded($event->user->username);
            }

            AuditLog::record('login', null, user: $event->user);
        });

        // With an unknown name the typed text is not kept: people often type their password there by mistake.
        Event::listen(fn (Failed $event) => AuditLog::record('login_failed', $event->user instanceof User ? $event->user : null));
    }

    /**
     * The password hashes and the sessions are in the database, so only the program itself may read the file. This runs
     * at every installation and update, even if there is nothing to migrate.
     */
    private function keepDatabasePrivate(): void
    {
        Event::listen([MigrationsEnded::class, NoPendingMigrations::class], function (): void {
            $database = (string) config('database.connections.sqlite.database');

            foreach (array_filter([$database, "{$database}-wal", "{$database}-shm"], is_file(...)) as $file) {
                @chmod($file, 0600);
            }
        });
    }

    /**
     * A broken rule is a readable message everywhere on the screens, not an error page.
     */
    private function showRuleViolations(): void
    {
        on('exception', function (object $component, Throwable $exception, callable $stopPropagation): void {
            if ($exception instanceof RuleViolation) {
                Notification::make()->danger()->title($exception->getMessage())->send();
                $stopPropagation();
            }
        });
    }
}
