<?php

namespace App\Filament\Pages;

use App\Support\Handbook;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

/**
 * The handbooks. An editor gets the one for editors, an admin all of them.
 */
class Help extends Page
{
    protected static ?string $slug = 'handbooks';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?int $navigationSort = 99;

    protected string $view = 'filament.help';

    #[Locked]
    public string $book = Handbook::BOOKS[0];

    public static function getNavigationGroup(): string
    {
        return __('System');
    }

    public static function getNavigationLabel(): string
    {
        return __('Handbooks');
    }

    public function mount(): void
    {
        $asked = request()->query('book');
        $this->book = is_string($asked) && in_array($asked, self::books(), true) ? $asked : Handbook::BOOKS[0];
    }

    public function getTitle(): string
    {
        return __('Handbooks');
    }

    protected function getViewData(): array
    {
        $books = array_map(fn (string $book): Handbook => new Handbook($book), array_combine(self::books(), self::books()));

        return ['handbook' => $books[$this->book], 'titles' => array_map(fn (Handbook $handbook): string => $handbook->title(), $books)];
    }

    /**
     * @return list<string>
     */
    private static function books(): array
    {
        return auth()->user()->isAdmin() ? Handbook::BOOKS : [Handbook::BOOKS[0]];
    }
}
