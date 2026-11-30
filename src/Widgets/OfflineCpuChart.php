<?php

namespace WindingDuke77\DutcTheme\Widgets;

use App\Filament\Server\Widgets\ServerCpuChart;

class OfflineCpuChart extends ServerCpuChart
{
    use ShowsWhileOffline;
}
