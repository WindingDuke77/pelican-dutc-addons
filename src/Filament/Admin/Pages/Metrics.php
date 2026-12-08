<?php

namespace WindingDuke77\DutcMetrics\Filament\Admin\Pages;

use App\Filament\Admin\Resources\Nodes\NodeResource;
use BackedEnum;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use WindingDuke77\DutcMetrics\Filament\Admin\Widgets\Breakdown;
use WindingDuke77\DutcMetrics\Fleet;
use WindingDuke77\DutcMetrics\Filament\Admin\Widgets\FleetStats;
use WindingDuke77\DutcMetrics\Filament\Widgets\UsageChart;

/** Fleet usage now, peaks and headroom over a range, and the same broken down by node, location, egg and tag. */
class Metrics extends Page
{
    use HasFiltersForm;

    /** Given to roles in Admin, Roles; Root Admin always has it. */
    public const PERMISSION = 'view dutc_metrics';

    protected static ?string $slug = 'metrics';

    protected static ?string $title = 'Metrics';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-chart-histogram';

    public static function canAccess(): bool
    {
        return (bool) user()?->can(self::PERMISSION);
    }

    public static function getNavigationGroup(): ?string
    {
        return NodeResource::getNavigationGroup();
    }

    public function getSubheading(): ?string
    {
        return 'CPU, memory, disk and network of every server on your nodes, sampled each minute.';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([UsageChart::rangeField()]);
    }

    public function content(Schema $schema): Schema
    {
        $by = Fleet::hasLocations() ? ['node', 'location', 'egg', 'tag'] : ['node', 'egg', 'tag'];
        $widgets = [
            FleetStats::class,
            ...array_map(fn (string $metric) => UsageChart::make(['metric' => $metric]), ['cpu', 'memory', 'disk', 'network']),
            ...array_map(fn (string $group) => Breakdown::make(['by' => $group]), $by),
        ];

        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
            Grid::make(['default' => 1, 'lg' => 2])->schema(fn (): array => $this->getWidgetsSchemaComponents($widgets)),
        ]);
    }
}
