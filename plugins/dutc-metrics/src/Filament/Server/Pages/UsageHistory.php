<?php

namespace WindingDuke77\DutcMetrics\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Models\Server;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use WindingDuke77\DutcMetrics\Filament\Widgets\UsageChart;

/** The server's CPU, memory, disk and network over the last hour to 30 days, for anyone who may see its console and live stats. */
class UsageHistory extends Page
{
    use HasFiltersForm;

    protected static ?string $slug = 'usage-history';

    protected static ?string $title = 'Usage history';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-chart-line';

    protected static ?int $navigationSort = 12;

    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && (bool) user()?->can(SubuserPermission::WebsocketConnect, $server);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([UsageChart::rangeField()]);
    }

    public function content(Schema $schema): Schema
    {
        $widgets = array_map(fn (string $metric) => UsageChart::make(['metric' => $metric]), ['cpu', 'memory', 'disk', 'network']);

        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
            Grid::make(['default' => 1, 'lg' => 2])->schema(fn (): array => $this->getWidgetsSchemaComponents($widgets)),
        ]);
    }
}
