<?php

namespace WindingDuke77\DutcServers\Filament\Server\Widgets;

use App\Enums\ContainerStatus;
use App\Enums\ServerResourceType as R;
use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Livewire\Attributes\Locked;

/**
 * CPU and memory graphs on Server Details, with a 1m / 5m switch. Pelican's console graphs are fed by the
 * console's live connection, so this one keeps its own short history instead: one sample every 5 seconds per server,
 * shared by everyone looking (a cache list, not per browser).
 */
class UsageChart extends ChartWidget
{
    private const STEP = 5;

    private const KEEP = 60; // 5 minutes of samples

    protected ?string $pollingInterval = '5s';

    protected ?string $maxHeight = '200px';

    #[Locked]
    public string $metric = 'cpu';

    public ?string $filter = '1m';

    public static function canView(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && !$server->isInConflictState();
    }

    public function getHeading(): string
    {
        $server = Filament::getTenant();
        $running = $server instanceof Server && $server->condition === ContainerStatus::Running;
        $now = !$running ? '--' : ($this->metric === 'cpu' ? $server->formatResource(R::CPU) : $server->formatResource(R::Memory));

        return ($this->metric === 'cpu' ? 'CPU Usage' : 'Memory Usage') . "  $now";
    }

    /** @return array<string, string> */
    protected function getFilters(): ?array
    {
        return ['1m' => '1m', '5m' => '5m'];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $samples = $this->samples();
        $samples = array_slice($samples, $this->filter === '5m' ? -self::KEEP : -12);

        return [
            'datasets' => [[
                'label' => $this->metric === 'cpu' ? 'CPU %' : 'Memory MiB',
                'data' => array_column($samples, 1),
                'fill' => true,
                'tension' => 0.3,
                'pointRadius' => 0,
            ]],
            'labels' => array_map(fn (array $s) => date('H:i:s', $s[0]), $samples),
        ];
    }

    protected function getOptions(): RawJs
    {
        // Filament's chart code sets animation.duration itself, so animation must stay an object.
        return RawJs::make('{ animation: { duration: 0 }, plugins: { legend: { display: false } }, scales: { y: { min: 0 }, x: { display: false } } }');
    }

    /** @return array<int, array{0: int, 1: float}> [time, value], oldest first */
    private function samples(): array
    {
        $server = Filament::getTenant();
        if (!$server instanceof Server) {
            return [];
        }

        $key = "dutc.usage.{$server->id}.{$this->metric}";
        $samples = cache()->get($key, []);
        $last = end($samples) ?: [0, 0];

        // One new sample per step for everyone; a stopped server records zero so the line drops.
        if (time() - $last[0] >= self::STEP) {
            $running = $server->condition === ContainerStatus::Running;
            $value = !$running ? 0 : ($this->metric === 'cpu'
                ? round(R::CPU->getResourceAmount($server), 1)
                : round(R::Memory->getResourceAmount($server) / 1048576));
            $samples[] = [time(), $value];
            $samples = array_slice($samples, -self::KEEP);
            cache()->put($key, $samples, now()->addMinutes(10));
        }

        return $samples;
    }
}
