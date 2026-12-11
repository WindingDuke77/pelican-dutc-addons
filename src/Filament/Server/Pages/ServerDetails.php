<?php

namespace WindingDuke77\DutcServers\Filament\Server\Pages;

use App\Enums\ContainerStatus;
use App\Enums\ServerResourceType as R;
use App\Enums\SubuserPermission;
use App\Enums\TablerIcon;
use App\Facades\Activity;
use App\Models\Server;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use WindingDuke77\DutcServers\Filament\Server\Widgets\UsageChart;
use WindingDuke77\DutcServers\Games;
use WindingDuke77\DutcServers\IdleWatch;
use WindingDuke77\DutcNetwork\Providers\DutcNetworkPluginProvider;
use WindingDuke77\DutcNetwork\Subdomains\ServerAddress;
use WindingDuke77\DutcServers\VersionSwitch;
use Throwable;

/**
 * The old panel's Server Details page: name (renamed in place), limits, live info (hostname, version, map, players,
 * uptime, address, node, ID), CPU and memory graphs, and its "switch edition or Minecraft version" tool.
 */
class ServerDetails extends Page
{
    protected static ?string $slug = 'details';

    protected static string|BackedEnum|null $navigationIcon = TablerIcon::InfoCircle;

    protected static ?int $navigationSort = 15;

    protected string $view = 'dutc-servers::server-details';

    /** The owner's crash alerts switch for this server (DUTC Servers' crash alerts). */
    public bool $crashAlerts = true;

    /** Server notes, plain text. */
    public string $notes = '';

    /** Idle shutdown: on or off, and after how many empty minutes. */
    public bool $idleOn = false;

    /** Typed loosely so a cleared box reaches the check below instead of failing. */
    public int|string|null $idleMinutes = 30;

    public static function getNavigationLabel(): string
    {
        return 'Server Details';
    }

    public function getTitle(): string
    {
        return 'Server Details';
    }

    public static function canAccess(): bool
    {
        return config('dutc-servers.details_page') && Filament::getTenant() instanceof Server;
    }

    public function mount(): void
    {
        $id = $this->server()->id;
        $this->crashAlerts = !DB::table('dutc_servers_crash_optout')->where('server_id', $id)->exists();

        if (config('dutc-servers.notes')) {
            $this->notes = (string) DB::table('dutc_servers_notes')->where('server_id', $id)->value('notes');
        }
        if ($this->canSwitchIdle()) {
            $minutes = DB::table('dutc_servers_idle')->where('server_id', $id)->value('minutes');
            [$this->idleOn, $this->idleMinutes] = [$minutes !== null, (int) ($minutes ?? 30)];
        }
    }

    /** Everyone who can open the page reads the notes; the owner and admins change them. */
    private function canEditNotes(): bool
    {
        $server = $this->server();

        return config('dutc-servers.notes') && (user()?->id === $server->owner_id || (bool) user()?->can('update', $server));
    }

    public function saveNotes(): void
    {
        abort_unless($this->canEditNotes(), 403);
        $this->validate(['notes' => ['nullable', 'string', 'max:5000']], ['notes.max' => 'Notes can be up to 5000 characters.']);

        DB::table('dutc_servers_notes')->upsert(
            [['server_id' => $this->server()->id, 'notes' => trim($this->notes), 'updated_by' => user()?->id, 'created_at' => now(), 'updated_at' => now()]],
            ['server_id'],
            ['notes', 'updated_by', 'updated_at'],
        );

        Notification::make()->title('Notes saved')->success()->send();
    }

    /** The owner only, while an admin has it on, for games the add-on can ask how many players are on. */
    private function canSwitchIdle(): bool
    {
        $server = $this->server();

        return config('dutc-servers.idle_shutdown') && user()?->id === $server->owner_id
            && Games::protocol(Games::kind((string) $server->egg?->name, (array) $server->egg?->tags)) !== null;
    }

    public function saveIdle(): void
    {
        abort_unless($this->canSwitchIdle(), 403);
        $this->validate(['idleMinutes' => ['required', 'integer', 'min:' . IdleWatch::MIN, 'max:' . IdleWatch::MAX]], [
            'idleMinutes.*' => 'Pick from ' . IdleWatch::MIN . ' to ' . IdleWatch::MAX . ' minutes.',
        ]);

        $id = $this->server()->id;
        $this->idleMinutes = (int) $this->idleMinutes;
        $this->idleOn
            ? DB::table('dutc_servers_idle')->upsert([['server_id' => $id, 'minutes' => $this->idleMinutes, 'created_at' => now(), 'updated_at' => now()]], ['server_id'], ['minutes', 'updated_at'])
            : DB::table('dutc_servers_idle')->where('server_id', $id)->delete();
        // The empty count starts again with the new setting.
        cache()->forget("dutc-servers.idle.$id");

        Notification::make()->title($this->idleOn ? "Stops after $this->idleMinutes empty minutes" : 'Idle shutdown off')->success()->send();
    }

    /** Alerts go to the owner only, so only the owner switches them, and only while an admin has them on. */
    private function canSwitchCrashAlerts(): bool
    {
        return config('dutc-servers.crash_alerts') && user()?->id === $this->server()->owner_id;
    }

    public function updatedCrashAlerts(): void
    {
        abort_unless($this->canSwitchCrashAlerts(), 403);

        $id = $this->server()->id;
        $this->crashAlerts
            ? DB::table('dutc_servers_crash_optout')->where('server_id', $id)->delete()
            : DB::table('dutc_servers_crash_optout')->insertOrIgnore(['server_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        Notification::make()->title($this->crashAlerts ? 'Crash alerts on' : 'Crash alerts off')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = $this->server();
        $running = $server->condition === ContainerStatus::Running;
        $query = $running ? $this->query($server) : null;
        $limit = fn (int $value, string $unit = 'MiB') => $value > 0 ? number_format($value) . " $unit" : 'Unlimited';

        return [
            'server' => $server,
            'crashSwitch' => $this->canSwitchCrashAlerts(),
            'notesShown' => (bool) config('dutc-servers.notes'),
            'notesEditable' => $this->canEditNotes(),
            'notesChanged' => config('dutc-servers.notes') ? DB::table('dutc_servers_notes')
                ->leftJoin('users', 'users.id', '=', 'dutc_servers_notes.updated_by')
                ->where('dutc_servers_notes.server_id', $server->id)
                ->first(['users.username', 'dutc_servers_notes.updated_at']) : null,
            'idleSwitch' => $this->canSwitchIdle(),
            'limits' => [
                'CPU' => $server->cpu > 0 ? $server->cpu . ' %' : 'Unlimited',
                'Memory' => $limit((int) $server->memory),
                'Disk' => $limit((int) $server->disk),
                'Backups' => (string) ($server->backup_limit ?? 0),
                'Databases' => (string) ($server->database_limit ?? 0),
                'Ports' => (string) ($server->allocation_limit ?? 0),
            ],
            'info' => [
                'Hostname' => $query['hostname'] ?? '--',
                'Version' => user()?->can(SubuserPermission::StartupRead, $server) ? ((new VersionSwitch())->versionValue($server) ?? '--') : '--',
                'Map' => $query['map'] ?? '--',
                'Players' => $query ? $query['current_players'] . ' / ' . $query['max_players'] . ' players' : '--',
                'Uptime' => $running ? $this->duration(R::Uptime->getResourceAmount($server)) : '--',
                // The primary subdomain when DUTC Network has one (as hosting panels often show a domain), else the IP and port.
                'Address' => (self::hasNetwork() ? ServerAddress::address($server) : null) ?? $server->allocation?->display_address ?? '--',
                'Node' => $server->node->name,
                'ID' => $server->uuid_short,
            ],
            'usage' => [
                'CPU' => $running ? $server->formatResource(R::CPU) : '--',
                'Memory' => $running ? $server->formatResource(R::Memory) : '--',
                'Disk' => $server->formatResource(R::Disk),
                'Status' => method_exists($server->condition, 'getLabel') ? $server->condition->getLabel() : '',
            ],
        ];
    }

    protected function getHeaderActions(): array
    {
        // "Primary domain" picks which subdomain is shown as the address (DUTC Network).
        return array_filter([
            self::hasNetwork() ? ServerAddress::chooseAction() : null,
            config('dutc-servers.version_switch') ? VersionSwitch::action() : null,
        ]);
    }

    /**
     * DUTC Network installed and enabled, and its domains wanted here (Admin, Plugins, DUTC Servers, Settings).
     * Pelican autoloads every add-on on disk, even disabled or uninstalled ones, so a class existing says nothing;
     * an add-on's provider is only loaded while it is enabled.
     */
    private static function hasNetwork(): bool
    {
        return config('dutc-servers.domains') && app()->providerIsLoaded(DutcNetworkPluginProvider::class);
    }

    /** The server is renamed right here; Pelican's own rename lives on Server Actions (its Settings page). */
    public function renameAction(): Action
    {
        $server = $this->server();

        return Action::make('rename')
            ->label('Update Server Name')
            ->link()
            ->authorize(fn () => (bool) user()?->can(SubuserPermission::SettingsRename, $server))
            ->modalHeading('Rename server')
            ->modalWidth('md')
            ->fillForm(fn () => ['name' => $server->name])
            ->schema([TextInput::make('name')->label('Server name')->required()->maxLength(191)])
            ->action(function (array $data) use ($server) {
                $old = $server->name;
                $server->forceFill(['name' => trim($data['name'])])->save();

                Activity::event('server:settings.rename')->property(['old' => $old, 'new' => $server->name])->log();
                Notification::make()->title('Server renamed')->success()->send();
            });
    }

    protected function getFooterWidgets(): array
    {
        return [UsageChart::make(['metric' => 'cpu']), UsageChart::make(['metric' => 'memory'])];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return ['md' => 2];
    }

    /** @return array<string, mixed>|null hostname, map and players from the Player Counter add-on, if installed */
    private function query(Server $server): ?array
    {
        if (!config('dutc-servers.players') || !app()->providerIsLoaded(\Boy132\PlayerCounter\Providers\PlayerCounterPluginProvider::class)) {
            return null;
        }

        // Same key and shape as the Slate theme's cards, so both share one query; [] means the query failed.
        $result = cache()->remember("dutc.query.$server->id", 30, function () use ($server): array {
            try {
                $result = $server->egg->gameQuery?->runQuery($server);
            } catch (Throwable) {
                return [];
            }

            return is_array($result) ? $result : [];
        });

        return $result ?: null;
    }

    private function duration(int $milliseconds): string
    {
        $minutes = intdiv($milliseconds, 60000);
        [$days, $hours, $mins] = [intdiv($minutes, 1440), intdiv($minutes % 1440, 60), $minutes % 60];

        return $days ? "{$days}d {$hours}h {$mins}m" : ($hours ? "{$hours}h {$mins}m" : "{$mins}m");
    }

    private function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }
}
