<?php

namespace WindingDuke77\DutcTheme\Widgets;

use App\Models\Server;
use Filament\Facades\Filament;
use WindingDuke77\DutcTheme\DutcThemePlugin;

/**
 * Pelican shows its console graphs only while a server is not offline, so stopping one made all four vanish and
 * starting it brought them back as loading boxes. For this theme's users the same graphs stand in, empty, while it is off.
 */
trait ShowsWhileOffline
{
    public static function canView(): bool
    {
        $server = Filament::getTenant();

        return config('dutc-theme.offline_graphs') && DutcThemePlugin::active() && $server instanceof Server && !$server->isInConflictState() && $server->retrieveStatus()->isOffline();
    }

    // Nothing to fetch (the graphs fill from the console's live stats), so no loading box first.
    public static function isLazyLoaded(): bool
    {
        return false;
    }
}
