<?php

namespace WindingDuke77\DutcPanel;

use Filament\Contracts\Plugin;
use Filament\Panel;
use WindingDuke77\DutcPanel\Filament\Admin\Pages\SingleSignOn;
use WindingDuke77\DutcPanel\Filament\Admin\Pages\Theming;
use WindingDuke77\DutcPanel\Filament\Admin\Resources\Emails\EmailResource;
use WindingDuke77\DutcPanel\Filament\Admin\Resources\EmailTemplates\EmailTemplateResource;

class DutcPanelPlugin implements Plugin
{
    public function getId(): string
    {
        return 'dutc-panel';
    }

    public function register(Panel $panel): void
    {
        Whitelabel::register($panel);

        if ($panel->getId() === 'admin') {
            $panel->pages([Theming::class, SingleSignOn::class])->resources([EmailTemplateResource::class, EmailResource::class]);
        }
    }

    public function boot(Panel $panel): void {}
}
