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

/** CPU or memory over the chosen range: the server's own on a server page, the whole fleet in admin. */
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
        $peak = (float) collect($this->points())->filter()->max($this->metric === 'cpu' ? 'cpu_max' : 'memory_max');

        return $this->metric === 'cpu' ? 'CPU, peak ' . Fleet::percent($peak) : 'Memory, peak ' . Fleet::bytes($peak);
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

        return [
            'datasets' => [[
                'label' => $this->metric === 'cpu' ? 'CPU %' : 'Memory MiB',
                // null leaves a gap where nothing was sampled (the node was down or the sampler was not running).
                'data' => array_map(fn (?object $point) => $point === null ? null
                    : ($this->metric === 'cpu' ? round((float) $point->cpu, 1) : round($point->memory / 1048576)), array_values($points)),
                'fill' => true,
                'tension' => 0.3,
                'pointRadius' => 0,
            ]],
            'labels' => array_map(fn (int $at) => Carbon::createFromTimestamp($at, $timezone)->format($format), array_keys($points)),
        ];
    }

    protected function getOptions(): RawJs
    {
        // Filament's chart code sets animation.duration itself, so animation must stay an object.
        return RawJs::make('{ animation: { duration: 0 }, plugins: { legend: { display: false } }, scales: { y: { min: 0 } } }');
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
