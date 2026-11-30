<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Resources\Packages\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\Packages\PackageResource;

class ManagePackages extends ManageRecords
{
    protected static string $resource = PackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New package'),
        ];
    }
}
