<?php

namespace WindingDuke77\DutcMetrics\Providers;

use App\Enums\TabPosition;
use App\Filament\Pages\Auth\EditProfile;
use App\Models\Role;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use WindingDuke77\DutcMetrics\Filament\Admin\Widgets\Breakdown;
use WindingDuke77\DutcMetrics\Filament\Admin\Widgets\FleetStats;
use WindingDuke77\DutcMetrics\Filament\Widgets\UsageChart;
use WindingDuke77\DutcMetrics\Jobs\SendMonthlyReports;
use WindingDuke77\DutcMetrics\Report;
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

        if (config('dutc-metrics.monthly_report')) {
            $this->monthlyReport();
        }
    }

    private function monthlyReport(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(function (): void {
                $month = Report::lastMonth(time(), (string) config('app.timezone'));
                // Only the first run for a month gets the key, so a month is never sent twice.
                if (cache()->add("dutc-metrics.report-sent.$month", true, now()->addDays(62))) {
                    SendMonthlyReports::dispatch($month);
                }
            })
                ->monthlyOn(1, '08:00')
                ->timezone((string) config('app.timezone'))
                ->name('dutc-metrics-monthly-report')
                ->withoutOverlapping(60);
        });

        // Saved as soon as it is flipped, so it stays out of the profile's own save, which writes only the user's columns.
        EditProfile::registerCustomTabs(TabPosition::After, Tab::make(Report::PROFILE_TAB)
            ->label('Usage report')
            ->icon('tabler-report-analytics')
            ->schema([
                Toggle::make('dutc_metrics_report')
                    ->label('Monthly usage report')
                    ->helperText('On the 1st of each month, one email per server you own about last month\'s CPU, memory, disk and network.')
                    ->formatStateUsing(fn () => !Report::optedOut((int) user()?->id))
                    ->dehydrated(false)
                    ->live()
                    ->afterStateUpdated(function (bool $state): void {
                        Report::setOptedOut((int) user()?->id, !$state);
                        Notification::make()->title('Saved')->success()->send();
                    }),
            ]));
    }
}
