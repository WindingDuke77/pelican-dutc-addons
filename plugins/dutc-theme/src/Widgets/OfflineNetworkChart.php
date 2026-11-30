<?php

namespace WindingDuke77\DutcTheme\Widgets;

use App\Filament\Server\Widgets\ServerNetworkChart;

class OfflineNetworkChart extends ServerNetworkChart
{
    use ShowsWhileOffline;
}
