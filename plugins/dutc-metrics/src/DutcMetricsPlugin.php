<?php

namespace WindingDuke77\DutcMetrics;

use Filament\Contracts\Plugin;
use Filament\Panel;
use WindingDuke77\DutcMetrics\Filament\Admin\Pages\Metrics;
use WindingDuke77\DutcMetrics\Filament\Server\Pages\UsageHistory;

class DutcMetricsPlugin implements Plugin
{
    public function getId(): string
    {
        return 'dutc-metrics';
    }

    public function register(Panel $panel): void
    {
        match ($panel->getId()) {
            'admin' => $panel->pages([Metrics::class]),
            'server' => $panel->pages([UsageHistory::class]),
            default => null,
        };
    }

    public function boot(Panel $panel): void {}
}
