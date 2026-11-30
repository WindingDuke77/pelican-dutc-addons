<?php

namespace WindingDuke77\DutcFiles;

use Filament\Contracts\Plugin;
use Filament\Panel;
use WindingDuke77\DutcFiles\Filament\Server\Pages\TrashPage;

class DutcFilesPlugin implements Plugin
{
    public function getId(): string
    {
        return 'dutc-files';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'server') {
            $panel->pages([TrashPage::class]);
        }
    }

    public function boot(Panel $panel): void {}
}
