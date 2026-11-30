<?php

namespace WindingDuke77\DutcMetrics\Filament\Admin\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\Locked;
use WindingDuke77\DutcMetrics\Filament\Admin\Pages\Metrics;
use WindingDuke77\DutcMetrics\Fleet;
use WindingDuke77\DutcMetrics\Rollup;

/** Use now, peaks and traffic per node, location, egg or tag; nodes and locations also show headroom. */
class Breakdown extends TableWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    #[Locked]
    public string $by = 'node';

    public static function canView(): bool
    {
        return (bool) user()?->can(Metrics::PERMISSION);
    }

    public function table(Table $table): Table
    {
        $limits = in_array($this->by, ['node', 'location'], true);
        $free = fn (string $field) => fn (array $record): ?string => $limits ? $record[$field] : null;

        return $table
            ->heading('By ' . $this->by)
            ->description('A peak is the highest combined use in one sample period of the range.' . ($limits ? ' Headroom is the node limit, with over-allocation, minus the peak.' : ''))
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->poll('60s')
            ->columns([
                TextColumn::make('name')->label(ucfirst($this->by)),
                TextColumn::make('servers')->label('Servers'),
                TextColumn::make('cpu')->label('CPU now'),
                TextColumn::make('cpu_peak')->label('CPU peak')->description($free('cpu_free')),
                TextColumn::make('memory')->label('Memory now'),
                TextColumn::make('memory_peak')->label('Memory peak')->description($free('memory_free')),
                TextColumn::make('disk')->label('Disk now')->description($free('disk_free')),
                TextColumn::make('network')->label('Network in, out'),
            ]);
    }

    /** @return array<string, array<string, string|int>> */
    private function rows(): array
    {
        abort_unless(static::canView(), 403);

        return array_map(fn (array $row) => [
            'name' => $row['name'],
            'servers' => $row['servers'],
            'cpu' => Fleet::percent($row['cpu']),
            'cpu_peak' => Fleet::percent($row['cpu_peak']),
            'cpu_free' => Fleet::headroom($row['cpu_limit'], $row['cpu_peak'], false),
            'memory' => Fleet::bytes($row['memory']),
            'memory_peak' => Fleet::bytes($row['memory_peak']),
            'memory_free' => Fleet::headroom($row['memory_limit'], $row['memory_peak'], true),
            'disk' => Fleet::bytes($row['disk']),
            'disk_free' => Fleet::headroom($row['disk_limit'], $row['disk'], true),
            'network' => Fleet::bytes($row['rx']) . ', ' . Fleet::bytes($row['tx']),
        ], Fleet::breakdown($this->by, Rollup::seconds($this->pageFilters['range'] ?? null)));
    }
}
