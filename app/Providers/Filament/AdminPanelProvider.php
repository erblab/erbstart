<?php

namespace App\Providers\Filament;

use App\Filament\Auth\ChangePassword;
use App\Filament\Auth\Login;
use App\Filament\LocalAvatarProvider;
use App\Filament\Support\ModelField;
use App\Filament\Support\StartButton;
use App\Http\Middleware\UseOwnLanguage;
use App\Models\Unit;
use App\Models\User;
use App\Support\Handbook;
use App\Support\Languages;
use App\Support\Version;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Component;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            // A model without a policy is refused instead of being open to everyone.
            ->strictAuthorization()
            ->databaseTransactions()
            ->profile(ChangePassword::class, isSimple: false)
            ->globalSearch(false)
            ->navigationGroups(['system' => NavigationGroup::make(fn (): string => __('System'))])
            // The log has wide rows.
            ->maxContentWidth(Width::Full)
            // On a wide screen it can be folded into a row of icons; the browser remembers it.
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('15rem')
            ->brandName('erbstart')
            // Always the program's own, so that nobody takes the editor for the start page.
            ->brandLogo(fn (): View => view('start.word-mark'))
            ->brandLogoHeight('2.2rem')
            ->colors(['primary' => $this->petrol()])
            ->defaultAvatarProvider(LocalAvatarProvider::class)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->authenticatedRoutes(fn () => Route::get('/handbooks/{language}/{picture}', fn (string $language, string $picture) => response()->file(
                Handbook::picture($language, $picture) ?? abort(404),
                ['Cache-Control' => 'private, max-age=31536000'],
            ))->name('handbook-picture'))
            // Without a page of its own /admin leads to the first menu item.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => new HtmlString(implode('', array_map(self::tag(...), ['fonts/bootstrap-icons/bootstrap-icons.min.css', 'css/editor.css', 'js/preview.js', 'js/unsaved.js']))))
            // Before the script, which asks this.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => new HtmlString('<meta name="unsaved" content="'.e(__('What you have written is not saved yet. Close it anyway?')).'">'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, StartButton::view(...))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): View => view('filament.back-to-start', ['isShown' => Unit::query()->exists()]))
            ->renderHook(PanelsRenderHook::USER_MENU_PROFILE_BEFORE, fn (): View => view('filament.who', ['user' => auth()->user()]))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): View => $this->credit(Version::current()))
            // A stranger does not have to know the version.
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn (): View => $this->credit(null))
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                UseOwnLanguage::class,
            ], isPersistent: true)
            ->userMenuItems([
                Action::make('language')->label(fn (): string => __('Language'))->icon(Heroicon::OutlinedLanguage)
                    ->modalWidth(Width::Medium)
                    ->modalDescription(fn (): string => __('It is about your own screens only. The language of the start page is set at Look.'))
                    ->fillForm(fn (): array => ['locale' => auth()->user()->locale])
                    ->schema([
                        ModelField::of(Select::make('locale'), User::class)->options(fn (): array => Languages::names())
                            ->placeholder(fn (): string => __('As the installation: :language', ['language' => Languages::names()[Languages::ofInstallation()] ?? Languages::ofInstallation()])),
                    ])
                    ->action(function (array $data, Component $livewire): void {
                        auth()->user()->update(['locale' => $data['locale']]);
                        // Every text of the page has to be made again.
                        $livewire->redirect(request()->header('referer') ?: Filament::getUrl());
                    }),
            ]);
    }

    private function credit(?string $version): View
    {
        return view('filament.credit', [
            'version' => $version,
            'asset' => self::marked(...),
            'target' => fn (): HtmlString => new HtmlString('target="_blank" rel="noopener"'),
        ]);
    }

    /**
     * The browser may keep the file for as long as its address, with the mark of its content, stays the same.
     */
    private static function marked(string $path): string
    {
        return asset($path).'?v='.substr((string) md5_file(public_path($path)), 0, 8);
    }

    private static function tag(string $path): string
    {
        $address = self::marked($path);

        return str_ends_with($path, '.css') ? "<link rel=\"stylesheet\" href=\"{$address}\">" : "<script src=\"{$address}\" defer></script>";
    }

    /**
     * Buttons use shade 600; this makes it exactly the brand colour #0e7490, which is Cyan 700 in the usual palette.
     * Under the mouse they turn to shade 500, which has to be dark enough for white letters, otherwise Filament goes for
     * a bright one instead of both.
     *
     * @return array<int, string>
     */
    private function petrol(): array
    {
        return [500 => 'oklch(0.548 0.099 223.115)', 600 => Color::Cyan[700], 700 => Color::Cyan[800], 800 => Color::Cyan[900]] + Color::Cyan;
    }
}
