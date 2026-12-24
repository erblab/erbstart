<?php

namespace App\Filament\Resources\Look\Pages;

use App\Filament\Resources\Look\LookResource;
use App\Filament\Support\EditLock;
use App\Models\Setting;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class EditLook extends EditRecord
{
    protected static string $resource = LookResource::class;

    /** How many times it has been saved since the page was opened. */
    #[Locked]
    public int $saved = 0;

    public function mount(int|string|null $record = null): void
    {
        parent::mount((string) Setting::current()->getKey());
    }

    public function getTitle(): string
    {
        return __('Look');
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Which page the preview shows stays as it was.
        return LookResource::state($this->setting()) + Arr::only($this->data ?? [], ['preview_unit', 'preview_mode']);
    }

    protected function afterFill(): void
    {
        EditLock::start($this->setting(), $this, 'data');
    }

    protected function beforeSave(): void
    {
        EditLock::check($this->setting(), $this, 'data', function (array $fields): void {
            $this->form->fillPartially(LookResource::state($this->setting()), $fields);
        });
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return LookResource::save($this->setting(), $data);
    }

    protected function afterSave(): void
    {
        $file = Arr::first(Arr::wrap($this->data[LookResource::FILE] ?? null));
        $file instanceof TemporaryUploadedFile && $file->delete();

        $this->saved++;
        $this->fillForm();
    }

    protected function getSavedNotification(): ?Notification
    {
        $notification = parent::getSavedNotification();

        return $notification === null ? null : LookResource::withView($notification, $this->setting());
    }

    protected function getFormActions(): array
    {
        return [$this->getSaveFormAction()];
    }

    private function setting(): Setting
    {
        /** @var Setting $setting */
        $setting = $this->getRecord();

        return $setting;
    }
}
