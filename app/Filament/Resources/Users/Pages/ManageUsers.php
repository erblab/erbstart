<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\TellsWhenItemIsGone;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageUsers extends ManageRecords
{
    use TellsWhenItemIsGone;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        // Filament would write the heading with capitals, which Hungarian does not do.
        return [CreateAction::make()->slideOver()->modalHeading(fn (CreateAction $action): string => (string) $action->getLabel())];
    }
}
