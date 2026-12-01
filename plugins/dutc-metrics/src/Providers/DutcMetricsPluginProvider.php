<?php

namespace WindingDuke77\DutcMetrics\Providers;

use App\Models\Role;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use WindingDuke77\DutcMetrics\Filament\Admin\Widgets\Breakdown;
use WindingDuke77\DutcMetrics\Filament\Admin\Widgets\FleetStats;
use WindingDuke77\DutcMetrics\Filament\Widgets\UsageChart;
use WindingDuke77\DutcMetrics\Sampler;

class DutcMetricsPluginProvider extends ServiceProvider
{
    public function register(): void
    {
        // A single "View" box in Admin, Roles, like Pelican's own Health page; the other actions mean nothing here.
        Role::registerCustomPermissions(['dutc_metrics' => ['view']]);
        Role::registerCustomModelIcon('dutc_metrics', 'tabler-chart-histogram');
    }

    public function boot(): void
    {
        // The widgets sit on pages rather than in a panel's widget list, so Livewire needs their names for later requests.
        Livewire::component('dutc-metrics-usage-chart', UsageChart::class);
        Livewire::component('dutc-metrics-fleet-stats', FleetStats::class);
        Livewire::component('dutc-metrics-breakdown', Breakdown::class);

        // With both pages off nothing shows the readings, so none are taken.
        if (!config('dutc-metrics.fleet_page') && !config('dutc-metrics.usage_history')) {
            return;
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(Sampler::class)->run())
                ->everyMinute()
                ->name('dutc-metrics-sample')
                // The lock lapses after 5 minutes, so a killed run cannot stop sampling for long.
                ->withoutOverlapping(5);
        });
    }
}
