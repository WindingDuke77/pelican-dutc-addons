<?php

namespace WindingDuke77\DutcMetrics\Filament\Widgets;

use App\Enums\SubuserPermission;
use App\Models\Server;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Forms\Components\ToggleButtons;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Livewire\Attributes\Locked;
use WindingDuke77\DutcMetrics\Filament\Admin\Pages\Metrics;
use WindingDuke77\DutcMetrics\Fleet;
use WindingDuke77\DutcMetrics\Rollup;

/** CPU, memory, disk or network over the chosen range: the server's own on a server page, the whole fleet in admin. */
class UsageChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $pollingInterval = '60s';

    protected ?string $maxHeight = '240px';

    #[Locked]
    public string $metric = 'cpu';

    /** @var array<int, ?object>|null */
    private ?array $points = null;

    /** The range picker both pages use. */
    public static function rangeField(): ToggleButtons
    {
        return ToggleButtons::make('range')
            ->label('Range')
            ->options(array_map(fn (array $range) => $range[0], Rollup::RANGES))
            ->default('24h')
            ->inline();
    }

    public static function canView(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server
            ? (bool) user()?->can(SubuserPermission::WebsocketConnect, $server)
            : (bool) user()?->can(Metrics::PERMISSION);
    }

    public function getHeading(): string
    {
        $points = collect($this->points())->filter();

        return match ($this->metric) {
            'memory' => 'Memory, peak ' . Fleet::bytes((float) $points->max('memory_max')),
            'disk' => 'Disk, peak ' . Fleet::bytes((float) $points->max('disk')),
            'network' => 'Network, ' . Fleet::bytes((float) $points->sum('rx')) . ' in, ' . Fleet::bytes((float) $points->sum('tx')) . ' out',
            default => 'CPU, peak ' . Fleet::percent((float) $points->max('cpu_max')),
        };
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $points = $this->points();
        $format = Rollup::seconds($this->pageFilters['range'] ?? null) > 86400 ? 'j M H:i' : 'H:i';
        $timezone = user()?->timezone ?? config('app.timezone');
        // label => [column, colour]; network's colours are the ones Pelican's own network chart uses.
        $lines = match ($this->metric) {
            'memory' => ['Memory' => ['memory', null]],
            'disk' => ['Disk' => ['disk', null]],
            'network' => ['In' => ['rx', 'rgba(100, 255, 105, 0.5)'], 'Out' => ['tx', 'rgba(96, 165, 250, 0.5)']],
            default => ['CPU' => ['cpu', null]],
        };
        $columns = array_column($lines, 0);
        $largest = (float) collect($points)->filter()->flatMap(fn (object $point) => array_map(fn (string $column) => (float) $point->{$column}, $columns))->max();
        [$per, $unit] = $this->metric === 'cpu' ? [1, '%'] : Fleet::unit($largest, (bool) config('panel.use_binary_prefix'));

        return [
            'datasets' => array_map(fn (string $label, array $line) => array_filter([
                'label' => "$label $unit",
                // null leaves a gap where nothing was sampled (the node was down or the sampler was not running).
                'data' => array_map(fn (?object $point) => $point === null ? null : round($point->{$line[0]} / $per, 2), array_values($points)),
                'fill' => true,
                'tension' => 0.3,
                'pointRadius' => 0,
                'backgroundColor' => $line[1], // Filament uses it for the line too
            ], fn ($value) => $value !== null), array_keys($lines), $lines),
            'labels' => array_map(fn (int $at) => Carbon::createFromTimestamp($at, $timezone)->format($format), array_keys($points)),
        ];
    }

    protected function getOptions(): RawJs
    {
        // Filament's chart code sets animation.duration itself, so animation must stay an object.
        $legend = $this->metric === 'network' ? 'true' : 'false';

        return RawJs::make("{ animation: { duration: 0 }, plugins: { legend: { display: $legend } }, scales: { y: { min: 0 } } }");
    }

    /** @return array<int, ?object> */
    private function points(): array
    {
        if (!static::canView()) {
            return [];
        }
        $server = Filament::getTenant();

        return $this->points ??= Fleet::series(Rollup::seconds($this->pageFilters['range'] ?? null), $server instanceof Server ? $server->id : null);
    }
}
