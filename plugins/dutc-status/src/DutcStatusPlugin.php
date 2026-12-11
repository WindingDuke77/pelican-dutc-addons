<?php

namespace WindingDuke77\DutcStatus;

use App\Contracts\Plugins\HasPluginSettings;
use App\Helpers\ProcessEnv;
use App\Models\Role;
use App\Traits\EnvironmentWriterTrait;
use Closure;
use Filament\Actions\Action;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\StatusPageResource;
use WindingDuke77\DutcStatus\Filament\App\Resources\StatusPages\StatusPageResource as OwnStatusPageResource;
use WindingDuke77\DutcStatus\Http\OwnDomain;
use WindingDuke77\DutcStatus\Models\Page;

class DutcStatusPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    public function getId(): string
    {
        return 'dutc-status';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'admin') {
            $panel->resources([StatusPageResource::class]);
        }
        if ($panel->getId() === 'app') {
            // That panel has no menu of its own, so the way in is the user menu.
            $panel->resources([OwnStatusPageResource::class])->userMenuItems([
                Action::make('dutc_status')->label('Status pages')->icon('tabler-heartbeat')
                    ->url(fn (): string => OwnStatusPageResource::getUrl(panel: 'app'))
                    ->visible(fn (): bool => OwnStatusPageResource::canViewAny()),
            ]);
        }
    }

    public function boot(Panel $panel): void {}

    /** Switches for the extras, with the setting each is kept in. */
    private const EXTRAS = [
        'alerts' => 'DUTC_STATUS_ALERTS',
        'posts' => 'DUTC_STATUS_POSTS',
        'player_counter' => 'DUTC_STATUS_PLAYER_COUNTER',
        'feeds' => 'DUTC_STATUS_FEEDS',
        'maintenance' => 'DUTC_STATUS_MAINTENANCE',
    ];

    public function getSettingsFormData(): array
    {
        return array_intersect_key(config('dutc-status'), array_flip(['main', 'target', 'who', 'roles', 'pages', 'servers', 'force_pin', 'own_domains', ...array_keys(self::EXTRAS)]));
    }

    public function getSettingsForm(): array
    {
        return [
            Section::make('Status pages')
                ->description('Each page\'s look, PIN and domain are on the page itself, in Admin, Status Pages.')
                ->schema([
                    Toggle::make('main')->label('The panel\'s own page')->helperText('Off: /status and its domain show nothing. Its history is kept.'),
                    TextInput::make('target')->label('Where page domains point')->maxLength(253)->placeholder(OwnDomain::panelHost())
                        ->helperText('The name shown in the DNS records. Empty is the panel\'s own address.')
                        ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                            if (filled($value) && Domains::normalise($value) === null) {
                                $fail('Enter a name such as panel.example.com, without http:// or a path.');
                            }
                        }),
                ]),
            Section::make('People\'s own pages')
                ->description('People make them in their account menu and add servers they own, or where a subuser may "Show this server on their own status page". Admin, Users changes these for one person.')
                ->columns()
                ->schema([
                    Radio::make('who')->label('Who can have a page')->options(Access::WHO)->default('nobody')->required()->live()->columnSpanFull(),
                    Select::make('roles')->label('Roles')->multiple()->columnSpanFull()
                        ->options(fn (): array => Role::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->visible(fn (Get $get): bool => $get('who') === 'roles')->required(fn (Get $get): bool => $get('who') === 'roles'),
                    TextInput::make('pages')->label('Pages per person')->numeric()->integer()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('servers')->label('Servers per page')->numeric()->integer()->minValue(1)->maxValue(500)->required(),
                    Toggle::make('force_pin')->label('Always ask for a PIN on people\'s pages')->columnSpanFull()
                        ->helperText('On: nobody can make their page public.'),
                    Toggle::make('own_domains')->label('People may use their own domain')->columnSpanFull()
                        ->helperText(fn (): string => 'They prove it is theirs with a TXT record. ' . Domains::helperNote()),
                ]),
            Section::make('Extras')->columns()->schema([
                Toggle::make('alerts')->label('Alerts')->helperText('Discord, e-mail or a panel notification when something goes down and works again. Set on each page.'),
                Toggle::make('posts')->label('Notices and maintenance')->helperText('Write news and problem updates on a page, and plan maintenance that counts no down time.'),
                Toggle::make('player_counter')->label('Players for more games')
                    ->helperText(fn (): string => 'Through the Player Counter plugin, numbers only. ' . (class_exists('Boy132\PlayerCounter\Models\GameQuery') ? 'It is on.' : 'It is not on now, so this does nothing yet.')),
                Toggle::make('feeds')->label('Badge and news feed')->helperText('For pages without a PIN: an uptime picture and an RSS feed.'),
                Toggle::make('maintenance')->label('Server maintenance')->helperText('Owners and admins put one server in maintenance from its Console. It counts no down time and sends no alerts.'),
            ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $values = [
            'DUTC_STATUS_MAIN' => ($data['main'] ?? false) ? 'true' : 'false',
            'DUTC_STATUS_TARGET' => (string) Domains::normalise($data['target'] ?? ''),
            'DUTC_STATUS_WHO' => array_key_exists($data['who'] ?? '', Access::WHO) ? $data['who'] : 'nobody',
            'DUTC_STATUS_ROLES' => implode(',', array_map('intval', (array) ($data['roles'] ?? []))),
            'DUTC_STATUS_PAGES' => (string) max(0, (int) ($data['pages'] ?? 1)),
            'DUTC_STATUS_SERVERS' => (string) max(1, (int) ($data['servers'] ?? 25)),
            'DUTC_STATUS_FORCE_PIN' => ($data['force_pin'] ?? false) ? 'true' : 'false',
            'DUTC_STATUS_OWN_DOMAINS' => ($data['own_domains'] ?? false) ? 'true' : 'false',
        ];
        foreach (self::EXTRAS as $key => $name) {
            $values[$name] = ($data[$key] ?? false) ? 'true' : 'false';
        }

        // A value the server environment sets (Docker) cannot be changed in .env, so it is named instead.
        $locked = array_keys(array_diff_key($values, ProcessEnv::except($values)));
        if ($writable = ProcessEnv::except($values)) {
            $this->writeToEnvironment($writable);
        }
        cache()->forget(OwnDomain::CACHE);
        Page::query()->get()->each->forget();

        Notification::make()
            ->title('Settings saved')
            ->body($locked ? 'Set by the server environment, so not changed here: ' . implode(', ', $locked) : null)
            ->status($locked ? 'warning' : 'success')
            ->send();
    }
}
