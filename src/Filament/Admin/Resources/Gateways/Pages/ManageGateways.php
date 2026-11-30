<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Resources\Gateways\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Gateways\GatewayResource;
use WindingDuke77\DutcNetwork\Models\Gateway;

class ManageGateways extends ManageRecords
{
    protected static string $resource = GatewayResource::class;

    public function getSubheading(): ?string
    {
        return 'Caddy servers that serve custom domains from one stable address, so customer DNS survives server transfers. The panel only sends a domain to Caddy once its DNS points at the gateway, and checks again every ten minutes.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('New gateway')
                ->tooltip('New gateway')
                ->icon('tabler-plus')
                ->after(fn (Gateway $record) => GatewayResource::pushAndNotify($record)),
        ];
    }
}
