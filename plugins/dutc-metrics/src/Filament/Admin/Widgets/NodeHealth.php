<?php

namespace WindingDuke77\DutcMetrics\Filament\Admin\Widgets;

use App\Models\Node;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use WindingDuke77\DutcMetrics\Filament\Admin\Pages\Metrics;
use WindingDuke77\DutcMetrics\Fleet;
use WindingDuke77\DutcMetrics\Health;

/** One row per node: whether Wings answers, its disk, memory and version, and its certificate. */
class NodeHealth extends TableWidget
{
    // The page hands every widget its filters.
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return config('dutc-metrics.node_health') && user()?->can(Metrics::PERMISSION);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Node health')
            ->description('Each node is asked at most once every 5 minutes. A Wings version is marked when it is older than the newest on your nodes.')
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Node'),
                TextColumn::make('status')->label('Wings')->badge()
                    ->color(fn (array $record) => $record['answering'] ? 'success' : 'danger'),
                TextColumn::make('version')->label('Version')
                    ->color(fn (array $record) => $record['behind'] ? 'warning' : null)
                    ->icon(fn (array $record) => $record['behind'] ? 'tabler-alert-triangle' : null)
                    ->description(fn (array $record) => $record['behind'] ? 'Newest is ' . $record['newest'] : null),
                TextColumn::make('disk')->label('Disk'),
                TextColumn::make('memory')->label('Memory'),
                TextColumn::make('certificate')->label('Certificate')->badge()
                    ->color(fn (array $record) => $record['level'])
                    ->description(fn (array $record) => $record['expires_on']),
            ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(): array
    {
        abort_unless(static::canView(), 403);

        $health = user()->accessibleNodes()->orderBy('name')->get()
            ->mapWithKeys(fn (Node $node) => [$node->id => ['name' => $node->name, 'https' => $node->scheme === 'https'] + Health::of($node)]);
        $newest = Health::newest($health->pluck('version')->all());

        return $health->map(function (array $node) use ($newest): array {
            $days = $node['expires'] !== null ? Health::days($node['expires'], time()) : null;

            return [
                'name' => $node['name'],
                'answering' => $node['answering'],
                'status' => $node['answering'] ? 'Answering' : 'Not answering',
                'version' => $node['version'] ?? 'Unknown',
                'behind' => Health::behind($node['version'], $newest),
                'newest' => $newest,
                'disk' => $node['answering'] ? Fleet::headroom($node['disk_total'], $node['disk_used'], true) : 'Unknown',
                'memory' => $node['answering'] ? Fleet::bytes($node['memory_used']) . ' used of ' . Fleet::bytes($node['memory_total']) : 'Unknown',
                'certificate' => match (true) {
                    !$node['https'] => 'No TLS',
                    $days === null => 'Not read',
                    $days < 0 => 'Expired',
                    default => $days === 1 ? '1 day' : "$days days",
                },
                'level' => $days === null ? ($node['https'] ? 'warning' : 'gray') : Health::level($days),
                'expires_on' => $node['expires'] !== null ? date('j M Y', $node['expires']) : null,
            ];
        })->all();
    }
}
