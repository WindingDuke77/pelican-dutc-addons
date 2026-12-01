<?php

namespace WindingDuke77\DutcNetwork\Filament\Server\Resources\Subdomains\Pages;

use Filament\Resources\Pages\ListRecords;
use WindingDuke77\DutcNetwork\Filament\Server\Resources\Subdomains\SubdomainResource;

class ListSubdomains extends ListRecords
{
    protected static string $resource = SubdomainResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }
}
