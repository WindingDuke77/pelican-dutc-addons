<?php

namespace WindingDuke77\DutcMetrics\Filament\Admin\Pages;

use App\Filament\Admin\Resources\Nodes\NodeResource;
use App\Models\Server;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Throwable;
use WindingDuke77\DutcMetrics\Notifications\MonthlyReport;
use WindingDuke77\DutcMetrics\Report;
use WindingDuke77\DutcMetrics\Filament\Admin\Widgets\Breakdown;
use WindingDuke77\DutcMetrics\Fleet;
use WindingDuke77\DutcMetrics\Filament\Admin\Widgets\FleetStats;
use WindingDuke77\DutcMetrics\Filament\Admin\Widgets\NodeHealth;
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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('previewReport')
                ->label('Preview report')
                ->icon('tabler-report-analytics')
                ->color('gray')
                ->visible(fn () => (bool) config('dutc-metrics.monthly_report'))
                ->modalHeading(fn () => 'Usage report for ' . Report::label(self::reportMonth()))
                ->modalDescription('The email a server\'s owner gets on the 1st. Send a test to see it in your own inbox.')
                ->schema([
                    Select::make('server')->label('Server')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search) => self::servers()->where('name', 'like', "%$search%")->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->getOptionLabelUsing(fn ($value) => self::servers()->whereKey($value)->value('name'))
                        ->required()
                        ->live(),
                    TextEntry::make('preview')->hiddenLabel()
                        ->state(fn (Get $get) => self::preview($get('server')))
                        ->listWithLineBreaks(),
                ])
                ->modalSubmitActionLabel('Send a test to me')
                ->action(function (array $data): void {
                    $server = self::servers()->find($data['server'] ?? null);
                    $report = $server ? Report::forServer($server->id, self::reportMonth()) : null;
                    if (!$report) {
                        Notification::make()->title('Nothing to send')->body('That server has no readings last month.')->warning()->send();

                        return;
                    }

                    try {
                        // Now rather than queued, so a mail problem shows here.
                        user()->notifyNow(new MonthlyReport($server, self::reportMonth(), $report));
                        Notification::make()->title('Test sent to ' . user()->email)->success()->send();
                    } catch (Throwable $exception) {
                        report($exception);
                        Notification::make()->title('Could not send the test')->body($exception->getMessage())->danger()->send();
                    }
                }),
        ];
    }

    private static function reportMonth(): string
    {
        return Report::lastMonth(time(), (string) config('app.timezone'));
    }

    /** Servers on the nodes the admin's role allows. */
    private static function servers(): \Illuminate\Database\Eloquent\Builder
    {
        return Server::query()->whereIn('node_id', user()?->accessibleNodes()->pluck('id')->all() ?? []);
    }

    /** @return string|string[] the email's text, line by line */
    private static function preview(mixed $serverId): string|array
    {
        $server = $serverId ? self::servers()->find($serverId) : null;
        if (!$server) {
            return 'Pick a server to see its report.';
        }
        $report = Report::forServer($server->id, self::reportMonth());
        if (!$report) {
            return 'No readings for this server last month, so its owner gets no email.';
        }

        $mail = (new MonthlyReport($server, self::reportMonth(), $report))->toMail($server->user ?? user());

        return ['Subject: ' . $mail->subject, $mail->greeting, ...$mail->introLines, ...$mail->outroLines];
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
            NodeHealth::class, // only when its setting is on, see its canView
            ...array_map(fn (string $metric) => UsageChart::make(['metric' => $metric]), ['cpu', 'memory', 'disk', 'network']),
            ...array_map(fn (string $group) => Breakdown::make(['by' => $group]), $by),
        ];

        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
            Grid::make(['default' => 1, 'lg' => 2])->schema(fn (): array => $this->getWidgetsSchemaComponents($widgets)),
        ]);
    }
}
