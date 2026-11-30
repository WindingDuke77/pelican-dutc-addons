<?php

namespace WindingDuke77\DutcNetwork;

use Filament\Contracts\Plugin;
use Filament\Panel;
use WindingDuke77\DutcNetwork\Filament\Admin\Pages\FirewallHealth;
use WindingDuke77\DutcNetwork\Filament\Admin\Pages\SubdomainRecords;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Gateways\GatewayResource;
use WindingDuke77\DutcNetwork\Filament\Server\Resources\CustomDomains\CustomDomainResource;

class DutcNetworkPlugin implements Plugin
{
    public function getId(): string
    {
        return 'dutc-network';
    }

    public function register(Panel $panel): void
    {
        match ($panel->getId()) {
            'admin' => $panel->resources([GatewayResource::class])->pages([FirewallHealth::class, SubdomainRecords::class]),
            'server' => $panel->resources([CustomDomainResource::class]),
            default => null,
        };
    }

    public function boot(Panel $panel): void {}
}
