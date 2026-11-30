<?php

namespace WindingDuke77\DutcGames;

use Filament\Contracts\Plugin;
use Filament\Panel;
use WindingDuke77\DutcGames\Filament\Admin\Resources\LibraryMods\LibraryModResource;
use WindingDuke77\DutcGames\Filament\Server\Pages\ModLibrary;
use WindingDuke77\DutcGames\Filament\Server\Pages\BackdoorScanner;
use WindingDuke77\DutcGames\Filament\Server\Pages\FastDl;
use WindingDuke77\DutcGames\Filament\Server\Pages\FiveMVersions;
use WindingDuke77\DutcGames\Filament\Server\Pages\HytaleMods;
use WindingDuke77\DutcGames\Filament\Server\Pages\RustPlugins;
use WindingDuke77\DutcGames\Filament\Server\Pages\Workshop;

class DutcGamesPlugin implements Plugin
{
    public function getId(): string
    {
        return 'dutc-games';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'admin') {
            $panel->resources([LibraryModResource::class]);
        }

        if ($panel->getId() === 'server') {
            $panel->pages([ModLibrary::class, BackdoorScanner::class, Workshop::class, FastDl::class, FiveMVersions::class, RustPlugins::class, HytaleMods::class]);
        }
    }

    public function boot(Panel $panel): void {}
}
