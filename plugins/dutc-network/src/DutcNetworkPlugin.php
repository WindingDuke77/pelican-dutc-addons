<?php

namespace WindingDuke77\DutcNetwork;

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
use WindingDuke77\DutcNetwork\Filament\Admin\Pages\FirewallHealth;
use WindingDuke77\DutcNetwork\Filament\Admin\Pages\SubdomainRecords;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Domains\DomainResource;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Gateways\GatewayResource;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Subdomains\SubdomainResource as AdminSubdomainResource;
use WindingDuke77\DutcNetwork\Filament\Server\Resources\CustomDomains\CustomDomainResource;
use WindingDuke77\DutcNetwork\Filament\Server\Resources\Subdomains\SubdomainResource;

class DutcNetworkPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    private const SWITCHES = [
        'gateways' => 'DUTC_NETWORK_GATEWAYS',
        'firewall' => 'DUTC_NETWORK_FIREWALL',
        'subdomains' => 'DUTC_NETWORK_SUBDOMAINS',
    ];

    public function getId(): string
    {
        return 'dutc-network';
    }

    public function register(Panel $panel): void
    {
        $on = fn (string $key): bool => (bool) config("dutc-network.$key");

        if ($panel->getId() === 'admin') {
            $panel
                ->resources(array_values(array_filter([
                    $on('gateways') ? GatewayResource::class : null,
                    $on('subdomains') ? AdminSubdomainResource::class : null,
                    $on('subdomains') ? DomainResource::class : null,
                ])))
                ->pages(array_values(array_filter([
                    $on('firewall') ? FirewallHealth::class : null,
                    $on('subdomains') ? SubdomainRecords::class : null,
                ])));
        }

        if ($panel->getId() === 'server') {
            $panel->resources(array_values(array_filter([
                $on('gateways') ? CustomDomainResource::class : null,
                $on('subdomains') ? SubdomainResource::class : null,
            ])));
        }
    }

    public function boot(Panel $panel): void {}

    public function getSettingsFormData(): array
    {
        return [
            ...collect(self::SWITCHES)->mapWithKeys(fn (string $env, string $key) => [$key => (bool) config("dutc-network.$key")])->all(),
            'subdomain_limit' => (int) config('dutc-network.subdomain_limit'),
            'reserved_names' => implode(', ', (array) config('dutc-network.reserved_names')),
        ];
    }

    public function getSettingsForm(): array
    {
        $tokenNote = match (true) {
            filled(config('dutc-network.cloudflare_own_token')) => 'Saved. Leave empty to keep it.',
            filled(config('dutc-network.cloudflare_token')) => 'Using the Subdomains plugin\'s token until one is saved here.',
            default => 'Not set.',
        };

        return [
            Section::make('Parts')
                ->description('A part that is off is not shown and does nothing. Its saved data is kept for when it is turned on again.')
                ->columns(3)
                ->schema([
                    Toggle::make('gateways')->label('Central Gateways and Custom Domains'),
                    Toggle::make('firewall')->label('Firewall Health'),
                    Toggle::make('subdomains')->label('Subdomains')->live(),
                ]),
            Section::make('Subdomains')
                ->description('Game subdomains such as play.example.com on Cloudflare, with the records set per egg in Admin, Subdomain Records.')
                ->visible(fn ($get) => (bool) $get('subdomains'))
                ->columns()
                ->schema([
                    TextInput::make('cloudflare_token')->label('Cloudflare API token')
                        ->password()->revealable()->autocomplete('new-password')->placeholder($tokenNote)
                        ->helperText('Create one at dash.cloudflare.com, My Profile, API Tokens, with Zone Read and DNS Edit on your domains.')
                        ->columnSpanFull(),
                    TextInput::make('subdomain_limit')->label('Subdomains each server may add')
                        ->helperText('Change it for one server on its admin page, Subdomains tab.')
                        ->numeric()->integer()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('reserved_names')->label('Names nobody may take')->helperText('Separated by commas.'),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $values = [];
        foreach (self::SWITCHES as $field => $env) {
            $values[$env] = ($data[$field] ?? false) ? 'true' : 'false';
        }

        // The subdomain fields are hidden while subdomains are off, and hidden fields are not sent: those keep what is saved.
        if (array_key_exists('subdomain_limit', $data)) {
            $values['DUTC_NETWORK_SUBDOMAIN_LIMIT'] = (string) max(0, min(100, (int) $data['subdomain_limit']));
            $values['DUTC_NETWORK_RESERVED_NAMES'] = implode(',', array_filter(array_map(
                fn (string $name) => strtolower(trim($name)),
                explode(',', (string) ($data['reserved_names'] ?? '')),
            )));
        }
        if (filled($token = trim((string) ($data['cloudflare_token'] ?? '')))) {
            $values['DUTC_NETWORK_CLOUDFLARE_TOKEN'] = $token;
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
