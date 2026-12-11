<?php

namespace WindingDuke77\DutcAdmin;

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
use WindingDuke77\DutcAdmin\Filament\Admin\Pages\EggCatalog;
use WindingDuke77\DutcAdmin\Filament\Admin\Pages\EggVariables;
use WindingDuke77\DutcAdmin\Filament\Admin\Pages\Migrator;
use WindingDuke77\DutcAdmin\Filament\Admin\Pages\Tags;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\Locations\LocationResource;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\Packages\PackageResource;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\RedactionRules\RedactionRuleResource;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\SwitchGroups\SwitchGroupResource;
use WindingDuke77\DutcAdmin\Filament\Admin\Widgets\EggUpdatesWidget;

class DutcAdminPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    /** Settings form field => the .env key config/dutc-admin.php reads it from. */
    private const SETTINGS = [
        'egg_catalog' => 'DUTC_ADMIN_EGG_CATALOG',
        'egg_variables' => 'DUTC_ADMIN_EGG_VARIABLES',
        'tags' => 'DUTC_ADMIN_TAGS',
        'packages' => 'DUTC_ADMIN_PACKAGES',
        'switch_groups' => 'DUTC_ADMIN_SWITCH_GROUPS',
        'redaction' => 'DUTC_ADMIN_REDACTION',
        'audit_export' => 'DUTC_ADMIN_AUDIT_EXPORT',
        'locations' => 'DUTC_ADMIN_LOCATIONS',
        'migrator' => 'DUTC_ADMIN_MIGRATOR',
        'server_actions' => 'DUTC_ADMIN_SERVER_ACTIONS',
        'egg_updates' => 'DUTC_ADMIN_EGG_UPDATES',
        'bulk_power' => 'DUTC_ADMIN_BULK_POWER',
        'egg_switching' => 'DUTC_EGG_SWITCHING',
        'catalog_cache_minutes' => 'DUTC_ADMIN_CATALOG_CACHE_MINUTES',
    ];

    public function getId(): string
    {
        return 'dutc-admin';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() !== 'admin') {
            return;
        }

        // Only the parts turned on in Admin, Plugins, DUTC Admin, Settings.
        $on = fn (string $key, string $class): ?string => config("dutc-admin.$key") ? $class : null;

        $panel
            ->pages(array_values(array_filter([
                $on('egg_catalog', EggCatalog::class),
                $on('egg_variables', EggVariables::class),
                $on('tags', Tags::class),
                $on('migrator', Migrator::class),
            ])))
            ->resources(array_values(array_filter([
                $on('packages', PackageResource::class),
                $on('switch_groups', SwitchGroupResource::class),
                $on('redaction', RedactionRuleResource::class),
                $on('locations', LocationResource::class),
            ])))
            ->widgets(array_values(array_filter([$on('egg_updates', EggUpdatesWidget::class)])));
    }

    public function boot(Panel $panel): void {}

    public function getSettingsFormData(): array
    {
        return collect(self::SETTINGS)->mapWithKeys(fn (string $env, string $key) => [$key => config("dutc-admin.$key")])->all();
    }

    public function getSettingsForm(): array
    {
        return [
            Section::make('Admin pages')
                ->description('A part that is off is not shown and does nothing. Its saved data is kept for when it is turned on again.')
                ->columns()
                ->schema([
                    Toggle::make('egg_catalog')->label('Egg Catalog'),
                    Toggle::make('egg_variables')->label('Egg Variables'),
                    Toggle::make('tags')->label('Tags'),
                    Toggle::make('packages')->label('Packages'),
                    Toggle::make('switch_groups')->label('Egg Switching'),
                    Toggle::make('redaction')->label('Redaction Rules')->helperText('Off also stops redacting new audit log entries.'),
                    Toggle::make('audit_export')->label('Export to CSV on the Activity page'),
                    Toggle::make('locations')->label('Locations'),
                    Toggle::make('migrator')->label('Migrator'),
                    Toggle::make('server_actions')->label('Clone and Create Package on the server page'),
                    Toggle::make('egg_updates')->label('Egg update notice')->helperText('Checks eggs in use against their source once a day.'),
                    Toggle::make('bulk_power')->label('Bulk power on the server list')->helperText('Start, stop, restart or kill the ticked servers.'),
                ]),
            Section::make('Options')
                ->columns()
                ->schema([
                    Toggle::make('egg_switching')->label('Server owners may switch eggs within a group'),
                    TextInput::make('catalog_cache_minutes')->label('Egg Catalog: fetch the list again after (minutes)')
                        ->numeric()->integer()->minValue(5)->maxValue(10080)->required(),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $values = [];
        foreach (self::SETTINGS as $field => $env) {
            $value = $data[$field] ?? null;
            $values[$env] = $field === 'catalog_cache_minutes'
                ? (string) max(5, min(10080, (int) ($value ?: config('dutc-admin.catalog_cache_minutes', 360))))
                : ($value ? 'true' : 'false');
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
