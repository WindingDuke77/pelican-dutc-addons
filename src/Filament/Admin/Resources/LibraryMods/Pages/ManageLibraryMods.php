<?php

namespace WindingDuke77\DutcGames\Filament\Admin\Resources\LibraryMods\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use WindingDuke77\DutcGames\Filament\Admin\Resources\LibraryMods\LibraryModResource;

class ManageLibraryMods extends ManageRecords
{
    protected static string $resource = LibraryModResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New mod')->icon('tabler-plus')->modalWidth('5xl')];
    }
}
