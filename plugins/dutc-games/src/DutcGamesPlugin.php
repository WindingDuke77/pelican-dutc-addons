<?php

namespace WindingDuke77\DutcGames;

use App\Contracts\Plugins\HasPluginSettings;
use App\Helpers\ProcessEnv;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use WindingDuke77\DutcGames\Filament\Admin\Resources\LibraryMods\LibraryModResource;
use WindingDuke77\DutcGames\Filament\Server\Pages\BackdoorScanner;
use WindingDuke77\DutcGames\Filament\Server\Pages\FastDl;
use WindingDuke77\DutcGames\Filament\Server\Pages\FiveMVersions;
use WindingDuke77\DutcGames\Filament\Server\Pages\HytaleMods;
use WindingDuke77\DutcGames\Filament\Server\Pages\ModLibrary;
use WindingDuke77\DutcGames\Filament\Server\Pages\RustPlugins;
use WindingDuke77\DutcGames\Filament\Server\Pages\Workshop;

class DutcGamesPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    /** Tool => [its server page, its label, the .env key that switches it]. */
    private const TOOLS = [
        'mod_library' => [ModLibrary::class, 'Mod Library', 'DUTC_GAMES_MOD_LIBRARY'],
        'backdoor_scanner' => [BackdoorScanner::class, 'Backdoor Scanner (Garry\'s Mod)', 'DUTC_GAMES_BACKDOOR_SCANNER'],
        'workshop' => [Workshop::class, 'Workshop (Garry\'s Mod)', 'DUTC_GAMES_WORKSHOP'],
        'fastdl' => [FastDl::class, 'FastDL (Source games)', 'DUTC_GAMES_FASTDL'],
        'fivem' => [FiveMVersions::class, 'FiveM Versions', 'DUTC_GAMES_FIVEM'],
        'rust' => [RustPlugins::class, 'Rust Plugins (uMod)', 'DUTC_GAMES_RUST'],
        'hytale' => [HytaleMods::class, 'Hytale Mods (CurseForge)', 'DUTC_GAMES_HYTALE'],
    ];

    /** Settings form field => [the .env key it is saved as, the config key that reads it]. */
    private const SETTINGS = [
        'backup_first' => ['DUTC_GAMES_BACKUP_FIRST', 'backup_first'],
    ];

    /** FastDL field => [.env key, config key under fastdl]. */
    private const FASTDL = [
        'fastdl_url' => ['DUTC_GAMES_FASTDL_URL', 'public_url'],
        'fastdl_endpoint' => ['DUTC_GAMES_FASTDL_ENDPOINT', 'disk.endpoint'],
        'fastdl_region' => ['DUTC_GAMES_FASTDL_REGION', 'disk.region'],
        'fastdl_bucket' => ['DUTC_GAMES_FASTDL_BUCKET', 'disk.bucket'],
    ];

    /** Secrets: never sent to the page; left empty, the saved one is kept. */
    private const SECRETS = [
        'fastdl_key' => 'DUTC_GAMES_FASTDL_KEY',
        'fastdl_secret' => 'DUTC_GAMES_FASTDL_SECRET',
        'curseforge_key' => 'DUTC_GAMES_CURSEFORGE_API_KEY',
    ];

    public function getId(): string
    {
        return 'dutc-games';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'admin' && config('dutc-games.tools.mod_library')) {
            $panel->resources([LibraryModResource::class]);
        }

        if ($panel->getId() === 'server') {
            $panel->pages(array_values(array_map(
                fn (array $tool) => $tool[0],
                array_filter(self::TOOLS, fn (string $key) => (bool) config("dutc-games.tools.$key"), ARRAY_FILTER_USE_KEY),
            )));
        }
    }

    public function boot(Panel $panel): void {}

    public function getSettingsFormData(): array
    {
        $data = ['fastdl_path_style' => (bool) config('dutc-games.fastdl.disk.use_path_style_endpoint')];
        foreach (self::TOOLS as $key => $tool) {
            $data[$key] = (bool) config("dutc-games.tools.$key");
        }
        foreach (self::FASTDL as $field => [, $configKey]) {
            $data[$field] = config("dutc-games.fastdl.$configKey");
        }
        foreach (self::SETTINGS as $field => [, $configKey]) {
            $data[$field] = (bool) config("dutc-games.$configKey");
        }

        return $data;
    }

    public function getSettingsForm(): array
    {
        $saved = fn (?string $value): string => filled($value) ? 'Saved. Leave empty to keep it.' : 'Not set.';
        $secret = fn (string $field, string $label, ?string $value) => TextInput::make($field)->label($label)
            ->password()->revealable()->autocomplete('new-password')->placeholder($saved($value));

        return [
            Section::make('Tools')
                ->description('A tool shows only on servers whose game it is for. A tool that is off is not shown on any server.')
                ->columns()
                ->schema(array_map(
                    fn (string $key) => Toggle::make($key)->label(self::TOOLS[$key][1])->live(),
                    array_keys(self::TOOLS),
                )),
            Section::make('Mods')
                ->schema([
                    Toggle::make('backup_first')->label('Backup first on mod installs and updates')
                        ->helperText('Offers to back up the server before a mod is installed or updated.'),
                ]),
            Section::make('FastDL bucket')
                ->description('Any S3 storage (Cloudflare R2, Backblaze B2, AWS and others). Players download from its public address.')
                ->visible(fn ($get) => (bool) $get('fastdl'))
                ->columns()
                ->schema([
                    TextInput::make('fastdl_url')->label('Public address')->url()->placeholder('https://fastdl.example.com')
                        ->helperText('Without a trailing slash. Each server gets its own folder.'),
                    TextInput::make('fastdl_endpoint')->label('S3 endpoint')->url()->placeholder('https://<account>.r2.cloudflarestorage.com'),
                    TextInput::make('fastdl_bucket')->label('Bucket')->helperText('Empty turns FastDL uploads off.'),
                    TextInput::make('fastdl_region')->label('Region')->placeholder('auto'),
                    $secret('fastdl_key', 'Access key', config('dutc-games.fastdl.disk.key')),
                    $secret('fastdl_secret', 'Secret key', config('dutc-games.fastdl.disk.secret')),
                    Toggle::make('fastdl_path_style')->label('Path-style addresses')->helperText('Needed by some self-hosted storage, such as MinIO.'),
                ]),
            Section::make('CurseForge')
                ->visible(fn ($get) => (bool) $get('hytale'))
                ->schema([
                    $secret('curseforge_key', 'API key', config('dutc-games.hytale.curseforge_own_key'))
                        ->helperText('From console.curseforge.com. When empty, the Modpack Manager plugin\'s key is used if it has one.'),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $values = [];
        foreach (self::TOOLS as $key => [, , $env]) {
            $values[$env] = ($data[$key] ?? false) ? 'true' : 'false';
        }
        foreach (self::SETTINGS as $field => [$env]) {
            $values[$env] = ($data[$field] ?? false) ? 'true' : 'false';
        }

        // FastDL's fields are hidden while it is off, and hidden fields are not sent: those keep what is saved.
        if (array_key_exists('fastdl_bucket', $data)) {
            foreach (self::FASTDL as $field => [$env]) {
                $values[$env] = trim((string) ($data[$field] ?? ''));
            }
            $values['DUTC_GAMES_FASTDL_PATH_STYLE'] = ($data['fastdl_path_style'] ?? false) ? 'true' : 'false';
        }

        foreach (self::SECRETS as $field => $env) {
            if (filled($value = trim((string) ($data[$field] ?? '')))) {
                $values[$env] = $value;
            }
        }

        // A value the server environment sets (Docker) cannot be changed in .env, so it is named instead.
        $locked = array_keys(array_diff_key($values, ProcessEnv::except($values)));
        if ($writable = ProcessEnv::except($values)) {
            $this->writeToEnvironment($writable);
        }

        // Pages turned on or off show from the next page load, as when Pelican enables a plugin.
        foreach (Filament::getPanels() as $panel) {
            $panel->clearCachedComponents();
        }

        Notification::make()
            ->title('Settings saved')
            ->body($locked ? 'Set by the server environment, so not changed here: ' . implode(', ', $locked) : null)
            ->status($locked ? 'warning' : 'success')
            ->send();
    }
}
