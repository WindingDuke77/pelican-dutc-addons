<?php

namespace WindingDuke77\DutcTheme\Providers;

use App\Enums\ConsoleWidgetPosition;
use App\Filament\Server\Pages\Console;
use Filament\Navigation\NavigationManager;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcTheme\Livewire\ServerSummary;
use WindingDuke77\DutcTheme\Navigation\SlateNavigationManager;
use WindingDuke77\DutcTheme\Widgets;
use Livewire\Livewire;

class DutcThemePluginProvider extends ServiceProvider
{
    public function register(): void
    {
        // Filament keeps one menu manager per request (scoped); ours only reorders the server menu.
        $this->app->scoped(NavigationManager::class, fn (): NavigationManager => new SlateNavigationManager());
    }

    public function boot(): void
    {
        // Files in resources/overrides shadow Pelican's views of the same name (the server cards);
        // each one renders Pelican's own file for users on another theme.
        View::prependLocation(plugin_path('dutc-theme', 'resources', 'overrides'));

        Livewire::component('slate-server-summary', ServerSummary::class);

        // Right after the console, where Pelican's own graphs go; only one set shows at a time.
        Console::registerCustomWidgets(ConsoleWidgetPosition::BelowConsole, [
            Widgets\OfflineCpuChart::class,
            Widgets\OfflineMemoryChart::class,
            Widgets\OfflineNetworkChart::class,
            Widgets\OfflineDiskIoChart::class,
        ]);
    }
}
