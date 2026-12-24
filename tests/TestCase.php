<?php

namespace Tests;

use App\Exceptions\RuleViolation;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    /** The folder of the ready-made start pages. */
    protected string $pages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pages = sys_get_temp_dir().'/erbstart-test-'.bin2hex(random_bytes(6));
        config(['erbstart.pages' => $this->pages]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->pages);

        parent::tearDown();
    }

    protected function assertRefused(callable $action, string $message = ''): RuleViolation
    {
        try {
            $action();
        } catch (RuleViolation $exception) {
            $this->addToAssertionCount(1);

            return $exception;
        }

        $this->fail($message ?: 'The rule let it through.');
    }

    protected function assertForbiddenToUser(callable $action, string $message = ''): void
    {
        try {
            $action();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail($message ?: 'The user was allowed to do it.');
    }

    /**
     * @return array{?string, string, string} title, readable body and raw HTML body of the latest notification
     */
    protected function notification(): array
    {
        app(NotificationMailbox::class)->flush();
        $list = new Notifications;
        $list->mount();
        $list->pullNotifications();
        $sent = $list->notifications->last();

        return [$sent?->getTitle(), html_entity_decode((string) $sent?->getBody()), (string) $sent?->getBody()];
    }
}
