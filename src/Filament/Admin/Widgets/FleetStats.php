<?php

namespace WindingDuke77\DutcMetrics\Filament\Admin\Widgets;

use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use WindingDuke77\DutcMetrics\Filament\Admin\Pages\Metrics;
use WindingDuke77\DutcMetrics\Fleet;
use WindingDuke77\DutcMetrics\Rollup;

class FleetStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return (bool) user()?->can(Metrics::PERMISSION);
    }

    protected function getStats(): array
    {
        abort_unless(static::canView(), 403);
        $range = $this->pageFilters['range'] ?? null;
        $fleet = Fleet::breakdown('fleet', Rollup::seconds($range))['fleet'] ?? Fleet::BLANK;
        $over = ' in the last ' . (Rollup::RANGES[$range] ?? Rollup::RANGES['24h'])[0];

        return [
            Stat::make('CPU now', Fleet::percent($fleet['cpu']))->description('Peak ' . Fleet::percent($fleet['cpu_peak']) . $over),
            Stat::make('Memory now', Fleet::bytes($fleet['memory']))->description('Peak ' . Fleet::bytes($fleet['memory_peak']) . $over),
            Stat::make('Disk now', Fleet::bytes($fleet['disk']))->description(Fleet::headroom($fleet['disk_limit'], $fleet['disk'], true)),
            Stat::make('CPU headroom at peak', Fleet::headroom($fleet['cpu_limit'], $fleet['cpu_peak'], false))->description('Node limits with over-allocation'),
            Stat::make('Memory headroom at peak', Fleet::headroom($fleet['memory_limit'], $fleet['memory_peak'], true))->description('Node limits with over-allocation'),
            Stat::make('Network', Fleet::bytes($fleet['rx']) . ' in, ' . Fleet::bytes($fleet['tx']) . ' out')->description('Received and sent' . $over),
        ];
    }
}
