<?php

namespace App\Filament\Support;

use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Locked;

/**
 * If the item of an open panel has been moved to the trash in the meantime, or the user may not change it any more,
 * Filament closes the panel without a word. The user has to know why.
 */
trait TellsWhenItemIsGone
{
    #[Locked]
    public bool $isPanelOpen = false;

    /** Saving and cancelling both close the panel through unmountAction(). */
    private bool $isClosedOnPurpose = false;

    #[Exposed]
    public function unmountAction(bool|string|null $cancelParentActions = null): void
    {
        $this->isClosedOnPurpose = true;
        parent::unmountAction($cancelParentActions);
    }

    public function dehydrateTellsWhenItemIsGone(): void
    {
        $isOpen = ($this->mountedActions ?? []) !== [];

        if ($this->isPanelOpen && ! $isOpen && ! $this->isClosedOnPurpose) {
            Notification::make()->warning()->persistent()
                ->title(__('This item has been moved to the trash in the meantime, so it cannot be saved'))
                ->body(__('Or you may not change it any more. The list shows the present state.'))
                ->send();
        }

        $this->isPanelOpen = $isOpen;
    }
}
