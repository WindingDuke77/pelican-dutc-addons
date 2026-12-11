<?php

namespace WindingDuke77\DutcServers;

use App\Contracts\Plugins\HasPluginSettings;
use App\Helpers\ProcessEnv;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use WindingDuke77\DutcServers\Filament\Admin\Pages\SplitterSettings;
use WindingDuke77\DutcServers\Filament\Server\Pages\BackupExplorer;
use WindingDuke77\DutcServers\Filament\Server\Pages\ServerDetails;
use WindingDuke77\DutcServers\Filament\Server\Pages\ServerSplitter;

class DutcServersPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    /** Settings form field => [the .env key it is saved as, the config key that reads it]. */
    private const SETTINGS = [
        'favourite_servers' => ['DUTC_SERVERS_FAVOURITES', 'favourite_servers'],
        'kill_button' => ['DUTC_SERVERS_KILL', 'kill_button'],
        'details_page' => ['DUTC_SERVERS_DETAILS', 'details_page'],
        'version_switch' => ['DUTC_SERVERS_VERSION_SWITCH', 'version_switch'],
        'backup_first' => ['DUTC_SERVERS_BACKUP_FIRST', 'backup_first'],
        'list_extras' => ['DUTC_SERVERS_LIST_EXTRAS', 'list_extras'],
        'reduced_logging' => ['DUTC_SERVERS_REDUCED_LOGGING', 'reduced_logging'],
        'backup_explorer' => ['DUTC_SERVERS_BACKUP_EXPLORER', 'backup_explorer'],
        'crash_alerts' => ['DUTC_SERVERS_CRASH_ALERTS', 'crash_alerts'],
        'list_tab' => ['DUTC_SERVERS_LIST_TAB', 'list_tab'],
        'notes' => ['DUTC_SERVERS_NOTES', 'notes'],
        'console_buttons' => ['DUTC_SERVERS_CONSOLE_BUTTONS', 'console_buttons'],
        'schedule_templates' => ['DUTC_SERVERS_SCHEDULE_TEMPLATES', 'schedule_templates'],
        'idle_shutdown' => ['DUTC_SERVERS_IDLE_SHUTDOWN', 'idle_shutdown'],
        'splitter' => ['DUTC_SPLITTER_ENABLED', 'splitter.enabled'],
        'domains' => ['DUTC_SERVERS_DOMAINS', 'domains'],
        'players' => ['DUTC_SERVERS_PLAYERS', 'players'],
        'switch_groups' => ['DUTC_SERVERS_SWITCH_GROUPS', 'switch_groups'],
        'status_maintenance' => ['DUTC_SERVERS_STATUS_MAINTENANCE', 'status_maintenance'],
        'explorer_max_entries' => ['DUTC_EXPLORER_MAX_ENTRIES', 'explorer.max_entries'],
    ];

    public function getId(): string
    {
        return 'dutc-servers';
    }

    public function register(Panel $panel): void
    {
        match ($panel->getId()) {
            'admin' => $panel->pages([SplitterSettings::class]),
            'server' => $panel->pages([ServerDetails::class, ServerSplitter::class, BackupExplorer::class]),
            default => null,
        };
    }

    public function boot(Panel $panel): void {}

    public function getSettingsFormData(): array
    {
        return collect(self::SETTINGS)->mapWithKeys(fn (array $keys, string $field) => [$field => config("dutc-servers.$keys[1]")])->all();
    }

    public function getSettingsForm(): array
    {
        // Says whether the add-on or plugin an extra uses is enabled, so a switch that changes nothing yet is clear.
        $uses = fn (string $name, string $provider): string => app()->providerIsLoaded($provider)
            ? "Uses $name."
            : "Uses $name, which is not enabled here, so this changes nothing until it is.";

        return [
            Section::make('Server pages')
                ->description('A part that is off is not shown; Pelican\'s own pages work as usual.')
                ->columns()
                ->schema([
                    Toggle::make('favourite_servers')->label('Favourite servers, listed first'),
                    Toggle::make('kill_button')->label('Kill button always on the console'),
                    Toggle::make('details_page')->label('Server Details page'),
                    Toggle::make('version_switch')->label('Change version'),
                    Toggle::make('backup_first')->label('Backup first on Change version')
                        ->helperText('Offers to back up the server before the version changes.'),
                    Toggle::make('list_extras')->label('Backup and subuser extras')
                        ->helperText('Storage and subuser boxes, the Game column on backups, 2FA and last active on subusers, the audit log by day.'),
                    Toggle::make('reduced_logging')->label('Reduced logging per subuser'),
                    Toggle::make('backup_explorer')->label('Backup Explorer'),
                    Toggle::make('crash_alerts')->label('Crash alerts')
                        ->helperText("Tells a server's owner, in the panel and by email, when it stops without anybody stopping it."),
                    Toggle::make('list_tab')->label('Users pick the server list tab that opens first')
                        ->helperText("On each user's profile, under Customization: My Servers, Others' Servers or All Servers."),
                    Toggle::make('notes')->label('Server notes')
                        ->helperText('A notes box on Server Details. Everyone on the server reads it; the owner and admins change it.'),
                    Toggle::make('console_buttons')->label('Saved console commands')
                        ->helperText('Up to 12 buttons above the console, each sending a saved command.'),
                    Toggle::make('schedule_templates')->label('Schedule templates')
                        ->helperText('"From a template" on the Schedules page: daily restart, nightly backup, restart every 12 hours.'),
                    Toggle::make('idle_shutdown')->label('Idle shutdown')
                        ->helperText('Owners can have a Minecraft Java, Source or Rust server stop when nobody has been on for a while.'),
                    Toggle::make('splitter')->label('Server Splitter')
                        ->helperText('Limits and eggs are set in Admin, Server Splitter.'),
                    TextInput::make('explorer_max_entries')->label('Backup Explorer: most files a backup may list')
                        ->numeric()->integer()->minValue(1000)->maxValue(1000000)->required(),
                ]),
            Section::make('Extras from other add-ons and plugins')
                ->description('DUTC Servers works the same without them. Each shows only while the one it uses is enabled.')
                ->schema([
                    Toggle::make('domains')->label('Primary domain as the address on Server Details')
                        ->helperText($uses('DUTC Network', 'WindingDuke77\DutcNetwork\Providers\DutcNetworkPluginProvider')),
                    Toggle::make('players')->label('Hostname, map and players on Server Details')
                        ->helperText($uses('the Player Counter plugin', 'Boy132\PlayerCounter\Providers\PlayerCounterPluginProvider')),
                    Toggle::make('switch_groups')->label("Egg switching groups in Change version")
                        ->helperText($uses('DUTC Admin', 'WindingDuke77\DutcAdmin\Providers\DutcAdminPluginProvider')),
                    Toggle::make('status_maintenance')->label('No crash alerts while DUTC Status shows maintenance')
                        ->helperText($uses('DUTC Status', 'WindingDuke77\DutcStatus\Providers\DutcStatusPluginProvider')),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $values = [];
        foreach (self::SETTINGS as $field => [$env]) {
            $value = $data[$field] ?? null;
            $values[$env] = $field === 'explorer_max_entries'
                ? (string) max(1000, min(1000000, (int) ($value ?: config('dutc-servers.explorer.max_entries', 100000))))
                : ($value ? 'true' : 'false');
        }

        // A value the server environment sets (Docker) cannot be changed in .env, so it is named instead.
        $locked = array_keys(array_diff_key($values, ProcessEnv::except($values)));
        if ($writable = ProcessEnv::except($values)) {
            $this->writeToEnvironment($writable);
        }

        Notification::make()
            ->title('Settings saved')
            ->body($locked ? 'Set by the server environment, so not changed here: ' . implode(', ', $locked) : null)
            ->status($locked ? 'warning' : 'success')
            ->send();
    }
}
