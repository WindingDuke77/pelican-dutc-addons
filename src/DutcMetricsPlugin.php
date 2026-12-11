<?php

namespace WindingDuke77\DutcMetrics;

use App\Contracts\Plugins\HasPluginSettings;
use App\Helpers\ProcessEnv;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use WindingDuke77\DutcMetrics\Filament\Admin\Pages\Metrics;
use WindingDuke77\DutcMetrics\Filament\Server\Pages\UsageHistory;

class DutcMetricsPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    private const SWITCHES = [
        'fleet_page' => 'DUTC_METRICS_FLEET',
        'usage_history' => 'DUTC_METRICS_USAGE_HISTORY',
        'locations' => 'DUTC_METRICS_LOCATIONS',
        'node_health' => 'DUTC_METRICS_NODE_HEALTH',
        'monthly_report' => 'DUTC_METRICS_MONTHLY_REPORT',
    ];

    /** Field => [.env key, step in seconds, hours per unit shown, least, most] (in the units shown). */
    private const KEEP = [
        'keep_1m' => ['DUTC_METRICS_KEEP_1M', 60, 1, 1, 168],
        'keep_5m' => ['DUTC_METRICS_KEEP_5M', 300, 24, 1, 90],
        'keep_1h' => ['DUTC_METRICS_KEEP_1H', 3600, 24, 7, 730],
    ];

    public function getId(): string
    {
        return 'dutc-metrics';
    }

    public function register(Panel $panel): void
    {
        match ($panel->getId()) {
            'admin' => config('dutc-metrics.fleet_page') ? $panel->pages([Metrics::class]) : null,
            'server' => config('dutc-metrics.usage_history') ? $panel->pages([UsageHistory::class]) : null,
            default => null,
        };
    }

    public function boot(Panel $panel): void {}

    public function getSettingsFormData(): array
    {
        $data = collect(self::SWITCHES)->mapWithKeys(fn (string $env, string $key) => [$key => config("dutc-metrics.$key")])->all();
        foreach (self::KEEP as $field => [, $step, $unit]) {
            $data[$field] = max(1, intdiv((int) config("dutc-metrics.keep_hours.$step"), $unit));
        }

        return $data;
    }

    public function getSettingsForm(): array
    {
        $keep = fn (string $field, string $label) => TextInput::make($field)->label($label)
            ->numeric()->integer()->minValue(self::KEEP[$field][3])->maxValue(self::KEEP[$field][4])->required();

        return [
            Section::make('Pages')
                ->description('With both pages off, no readings are taken.')
                ->columns()
                ->schema([
                    Toggle::make('fleet_page')->label('Admin, Metrics'),
                    Toggle::make('usage_history')->label('Usage History on each server'),
                    Toggle::make('locations')->label('Breakdown by location')
                        ->helperText(app()->providerIsLoaded('WindingDuke77\DutcAdmin\Providers\DutcAdminPluginProvider')
                            ? 'Uses DUTC Admin\'s Locations.'
                            : 'Uses DUTC Admin\'s Locations, which is not enabled here, so this changes nothing until it is.'),
                    Toggle::make('node_health')->label('Node health')
                        ->helperText('Disk, memory, Wings version and certificate of each node on Admin, Metrics.'),
                    Toggle::make('monthly_report')->label('Monthly usage report')
                        ->helperText('Emails each server owner last month\'s usage on the 1st. Users can turn it off on their profile.'),
                ]),
            Section::make('How long readings are kept')
                ->description('Longer keeps more rows in the database. Charts use the finest readings that cover their range.')
                ->columns(3)
                ->schema([
                    $keep('keep_1m', 'Every minute (hours)'),
                    $keep('keep_5m', 'Every 5 minutes (days)'),
                    $keep('keep_1h', 'Every hour (days)'),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $values = [];
        foreach (self::SWITCHES as $field => $env) {
            $values[$env] = ($data[$field] ?? false) ? 'true' : 'false';
        }
        foreach (self::KEEP as $field => [$env, $step, $unit, $min, $max]) {
            $shown = (int) ($data[$field] ?? 0) ?: intdiv((int) config("dutc-metrics.keep_hours.$step"), $unit);
            $values[$env] = (string) (max($min, min($max, $shown)) * $unit);
        }

        // A value the server environment sets (Docker) cannot be changed in .env, so it is named instead.
        $locked = array_keys(array_diff_key($values, ProcessEnv::except($values)));
        if ($writable = ProcessEnv::except($values)) {
            $this->writeToEnvironment($writable);
        }

        // Pages turned on or off show from the next page load, as when Pelican enables a plugin.
        foreach (Filament::getPanels() as $panel) {
            $panel->clearCachedComponents();
        }

        Notification::make()
            ->title('Settings saved')
            ->body($locked ? 'Set by the server environment, so not changed here: ' . implode(', ', $locked) : null)
            ->status($locked ? 'warning' : 'success')
            ->send();
    }
}
