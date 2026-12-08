<?php

namespace WindingDuke77\DutcTheme;

use App\Contracts\Plugins\HasPluginSettings;
use App\Contracts\Plugins\HasTheme;
use App\Enums\CustomizationKey;
use App\Helpers\ProcessEnv;
use App\Traits\EnvironmentWriterTrait;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use App\Enums\TablerIcon;
use App\Filament\App\Resources\Servers\Pages\ListServers;
use App\Filament\Server\Pages\Console;
use App\Filament\Pages\Auth\EditProfile;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use App\Enums\ContainerStatus;
use App\Models\Server;
use App\Services\Helpers\PluginService;
use App\Services\Helpers\ThemeService;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;

class DutcThemePlugin implements HasPluginSettings, HasTheme
{
    use EnvironmentWriterTrait;

    // Greys measured from the old panel: 950 is the page, 900 the sidebar and cards, 400 the muted text.
    public const SLATE = [
        50 => 'oklch(0.975 0.003 275)',
        100 => 'oklch(0.931 0.005 275)',
        200 => 'oklch(0.85 0.012 268)',
        300 => 'oklch(0.715 0.023 266)',
        400 => 'oklch(0.661 0.023 264)',
        500 => 'oklch(0.53 0.02 264)',
        600 => 'oklch(0.4 0.016 264)',
        700 => 'oklch(0.293 0.012 264)',
        800 => 'oklch(0.245 0.01 262)',
        900 => 'oklch(0.199 0.007 258)',
        950 => 'oklch(0.164 0.006 271)',
    ];

    public function getId(): string
    {
        return 'dutc-theme';
    }

    /** Whether the signed-in user sees this theme (their pick, or the panel default). Asked once per request. */
    public static function active(): bool
    {
        return once(fn () => app(ThemeService::class)->isActive('dutc-theme'));
    }

    public function register(Panel $panel): void
    {
        // The old panel was dark only and the theme only styles dark mode; users on another theme keep their choice.
        // Dark is forced unless light mode is allowed in Settings; then each user's own choice in their profile works.
        $panel->darkMode(true, isForced: fn () => self::active() && !config('dutc-theme.light_mode'));

        if ($panel->getId() !== 'app') {
            return;
        }

        // The stock server list has no menu; the old panel had a left sidebar there, so give it one.
        // This is not tied to the theme being picked: a user on another theme still gets the sidebar.
        $profile = fn (string $tab = '') => fn () => EditProfile::getUrl($tab ? ['tab' => "$tab::data::tab"] : [], panel: 'app');
        $onProfile = fn (string $tab = '') => fn () => request()->routeIs('filament.app.auth.profile')
            && str_starts_with((string) request()->query('tab', '::'), "$tab::");

        $panel
            ->navigation(true)
            // Same rule the other panels use, so a user who prefers the top bar keeps it.
            ->topbar(fn () => in_array(user()?->getCustomization(CustomizationKey::TopNavigation), ['topbar', 'mixed', true], true))
            ->navigationItems([
                NavigationItem::make('My Servers')
                    ->icon(TablerIcon::Server)
                    ->url(fn () => ListServers::getUrl(panel: 'app'))
                    ->isActiveWhen(fn () => request()->routeIs('filament.app.resources.servers.*'))
                    ->sort(-10),
                NavigationItem::make('Account Settings')->icon(TablerIcon::User)->url($profile())->isActiveWhen($onProfile())->sort(50),
                NavigationItem::make('API Keys')->icon(TablerIcon::Code)->url($profile('api-keys'))->isActiveWhen($onProfile('api-keys'))->sort(51),
                NavigationItem::make('SSH Keys')->icon(TablerIcon::Key)->url($profile('ssh-keys'))->isActiveWhen($onProfile('ssh-keys'))->sort(52),
                NavigationItem::make('Administrate')
                    ->icon(TablerIcon::Settings)
                    ->url(fn () => Filament::getPanel('admin')->getUrl())
                    ->visible(fn () => (bool) user()?->canAccessPanel(Filament::getPanel('admin')))
                    ->sort(90),
            ]);
    }

    public function boot(Panel $panel): void {}

    /** Settings form field => the .env key config/dutc-theme.php reads it from. */
    private const SETTINGS = [
        'favourites' => 'DUTC_THEME_FAVOURITES',
        'domains' => 'DUTC_THEME_DOMAINS',
        'players' => 'DUTC_THEME_PLAYERS',
        'offline_graphs' => 'DUTC_THEME_OFFLINE_GRAPHS',
        'notification_links' => 'DUTC_THEME_NOTIFICATION_LINKS',
        'light_mode' => 'DUTC_THEME_LIGHT_MODE',
    ];

    public function getSettingsFormData(): array
    {
        return collect(self::SETTINGS)->mapWithKeys(fn (string $env, string $key) => [$key => (bool) config("dutc-theme.$key")])->all();
    }

    public function getSettingsForm(): array
    {
        // Says whether the add-on or plugin an extra uses is enabled, so a switch that changes nothing yet is clear.
        $uses = fn (string $name, string $provider): string => app()->providerIsLoaded($provider)
            ? "Uses $name."
            : "Uses $name, which is not enabled here, so this changes nothing until it is.";

        return [
            Section::make('Extras from other add-ons and plugins')
                ->description('The theme works the same without them. Each shows only while the one it uses is enabled.')
                ->schema([
                    Toggle::make('favourites')->label('Favourite stars on server cards and in the sidebar')
                        ->helperText($uses('DUTC Servers', 'WindingDuke77\DutcServers\Providers\DutcServersPluginProvider')),
                    Toggle::make('domains')->label("A server's domain instead of its IP and port")
                        ->helperText($uses('DUTC Network', 'WindingDuke77\DutcNetwork\Providers\DutcNetworkPluginProvider')),
                    Toggle::make('players')->label('Players on server cards and in the sidebar')
                        ->helperText($uses('the Player Counter plugin', 'Boy132\PlayerCounter\Providers\PlayerCounterPluginProvider')),
                ]),
            Section::make('Look')
                ->schema([
                    Toggle::make('light_mode')->label('Let users pick light mode')
                        ->helperText('Off: always dark. On: the light, dark and system choice in each user profile works, with a light version of the theme. The console terminal stays dark.'),
                ]),
            Section::make('Console and notifications')
                ->schema([
                    Toggle::make('offline_graphs')->label('Keep the console graphs while a server is off')
                        ->helperText('Pelican hides them; with this on they stay, empty, so the page does not jump.'),
                    Toggle::make('notification_links')->label('Web addresses in notifications open in a new tab'),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $values = [];
        foreach (self::SETTINGS as $field => $env) {
            $values[$env] = ($data[$field] ?? false) ? 'true' : 'false';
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

    public function getThemeColors(): array
    {
        return [
            'gray' => self::SLATE,
            'primary' => Color::Blue,
        ];
    }

    public function getThemeFont(): ?string
    {
        return 'Inter';
    }

    public function getThemeViteEntry(): string|array|null
    {
        $entry = 'plugins/dutc-theme/resources/css/slate.css';

        // A new Docker image replaces public/build without rebuilding plugins; Vite would then throw on every page.
        // Without the built CSS the panel still works, just unstyled, until the rebuild below finishes.
        // static: the queued closure below must not carry this plugin object along.
        $built = static fn (): bool => is_file($manifest = public_path('build/manifest.json')) && str_contains((string) file_get_contents($manifest), "\"$entry\"");

        if (is_file(public_path('hot')) || $built()) {
            return $entry;
        }

        // Rebuild in the background, as Install does (yarn build by the queue worker); at most once an hour, and
        // never on the sync queue, where it would hold up this page for minutes. A build that worked clears the
        // hour, so the next new container (another image update) rebuilds straight away too.
        if (config('queue.default') !== 'sync' && Cache::add('dutc-theme.rebuild-assets', true, now()->addHour())) {
            dispatch(static function () use ($built) {
                if (app(PluginService::class)->buildAssets() && $built()) {
                    Cache::forget('dutc-theme.rebuild-assets');
                }
            });
        }

        return null;
    }

    public function getThemeRenderHooks(): array
    {
        return [
            // Server name, status and usage above the server menu, as in the old panel.
            PanelsRenderHook::SIDEBAR_NAV_START => function (): string {
                $server = Filament::getCurrentPanel()?->getId() === 'server' ? Filament::getTenant() : null;

                return $server instanceof Server
                    ? Blade::render('@livewire("slate-server-summary", ["server" => $server], key("slate-summary-" . $server->id))', ['server' => $server])
                    : '';
            },
            // Role line and sign-out button beside the user in the sidebar footer.
            PanelsRenderHook::SIDEBAR_FOOTER => fn (): string => view('dutc-theme::sidebar-footer')->render(),
            // "5 servers  • 2 online" beside the server list title.
            PanelsRenderHook::PAGE_HEADER_HEADING_AFTER => function (array $scopes = []): string {
                if (!in_array(ListServers::class, $scopes, true) || !user()) {
                    return '';
                }

                // Only Pelican's cached statuses (the cards keep them fresh), so the heading never waits on a node.
                $uuids = user()->accessibleServers()->pluck('servers.uuid');
                $online = collect(cache()->many($uuids->map(fn (string $uuid) => "servers.$uuid.status")->all()))
                    ->filter(fn ($status) => $status === ContainerStatus::Running || $status === ContainerStatus::Running->value)
                    ->count();

                return view('dutc-theme::server-count', ['total' => $uuids->count(), 'online' => $online])->render();
            },
            // Console font and colours of the old panel, plus the font itself; the console graphs' look and links in
            // notifications.
            PanelsRenderHook::HEAD_END => fn (): string => view('dutc-theme::console-look')->render() . view('dutc-theme::page-scripts')->render(),
            // Uptime, command history and pop-out in the console's title bar.
            PanelsRenderHook::PAGE_START => fn (array $scopes = []): string => in_array(Console::class, $scopes, true)
                ? view('dutc-theme::console-toolbar')->render()
                : '',
            // "host - version" under every page, as the old panel did.
            PanelsRenderHook::PAGE_END => fn (): string => view('dutc-theme::page-footer')->render(),
        ];
    }
}
