<?php

namespace WindingDuke77\DutcTheme\Widgets;

use App\Filament\Server\Widgets\ServerDiskIoChart;

class OfflineDiskIoChart extends ServerDiskIoChart
{
    use ShowsWhileOffline;
}
