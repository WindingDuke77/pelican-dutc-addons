<?php

namespace WindingDuke77\DutcAdmin;

use Filament\Contracts\Plugin;
use Filament\Panel;
use WindingDuke77\DutcAdmin\Filament\Admin\Pages\EggCatalog;
use WindingDuke77\DutcAdmin\Filament\Admin\Pages\EggVariables;
use WindingDuke77\DutcAdmin\Filament\Admin\Pages\Migrator;
use WindingDuke77\DutcAdmin\Filament\Admin\Pages\Tags;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\Locations\LocationResource;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\Packages\PackageResource;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\RedactionRules\RedactionRuleResource;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\SwitchGroups\SwitchGroupResource;

class DutcAdminPlugin implements Plugin
{
    public function getId(): string
    {
        return 'dutc-admin';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'admin') {
            $panel
                ->pages([EggCatalog::class, EggVariables::class, Tags::class, Migrator::class])
                ->resources([PackageResource::class, SwitchGroupResource::class, RedactionRuleResource::class, LocationResource::class]);
        }
    }

    public function boot(Panel $panel): void {}
}
