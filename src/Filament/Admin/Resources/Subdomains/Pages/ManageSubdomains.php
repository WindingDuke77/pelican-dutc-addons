<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Resources\Subdomains\Pages;

use Filament\Resources\Pages\ManageRecords;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Subdomains\SubdomainResource;

class ManageSubdomains extends ManageRecords
{
    protected static string $resource = SubdomainResource::class;

    public function getSubheading(): ?string
    {
        return 'Easy addresses such as play.example.com for game servers, on Cloudflare. The records each one gets are set per egg in Subdomain Records.';
    }

    protected function getHeaderActions(): array
    {
        return SubdomainResource::headerActions();
    }
}
