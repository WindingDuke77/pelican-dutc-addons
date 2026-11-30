<?php

namespace WindingDuke77\DutcTheme\Widgets;

use App\Filament\Server\Widgets\ServerMemoryChart;

class OfflineMemoryChart extends ServerMemoryChart
{
    use ShowsWhileOffline;
}
