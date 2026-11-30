<?php

namespace WindingDuke77\DutcServers;

use Filament\Contracts\Plugin;
use Filament\Panel;
use WindingDuke77\DutcServers\Filament\Admin\Pages\SplitterSettings;
use WindingDuke77\DutcServers\Filament\Server\Pages\BackupExplorer;
use WindingDuke77\DutcServers\Filament\Server\Pages\ServerDetails;
use WindingDuke77\DutcServers\Filament\Server\Pages\ServerSplitter;

class DutcServersPlugin implements Plugin
{
    public function getId(): string
    {
        return 'dutc-servers';
    }

    public function register(Panel $panel): void
    {
        match ($panel->getId()) {
            'admin' => $panel->pages([SplitterSettings::class]),
            'server' => $panel->pages([ServerDetails::class, ServerSplitter::class, BackupExplorer::class]),
            default => null,
        };
    }

    public function boot(Panel $panel): void {}
}
