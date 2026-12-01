<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Resources\Domains\Pages;

use Filament\Resources\Pages\ManageRecords;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Domains\DomainResource;

class ManageDomains extends ManageRecords
{
    protected static string $resource = DomainResource::class;

    public function getSubheading(): ?string
    {
        return 'The Cloudflare domains game subdomains go under, such as play.example.com under example.com.';
    }
}
