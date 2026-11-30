<?php

namespace WindingDuke77\DutcNetwork\Filament\Server\Resources\CustomDomains\Pages;

use Filament\Resources\Pages\ListRecords;
use WindingDuke77\DutcNetwork\Filament\Server\Resources\CustomDomains\CustomDomainResource;

class ListCustomDomains extends ListRecords
{
    protected static string $resource = CustomDomainResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }
}
