<?php

namespace WindingDuke77\DutcNetwork\Providers;

use App\Models\Server;
use Boy132\Subdomains\Filament\Admin\Resources\Servers\RelationManagers\SubdomainRelationManager;
use Boy132\Subdomains\Filament\Server\Resources\Subdomains\Pages\ListSubdomains;
use Boy132\Subdomains\Models\Subdomain;
use Boy132\Subdomains\Services\SubdomainService;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Throwable;
use WindingDuke77\DutcNetwork\Subdomains\PairedRecords;
use WindingDuke77\DutcNetwork\Subdomains\PairedSubdomainService;

class SubdomainRecordsProvider extends ServiceProvider
{
    /**
     * With the official Subdomains plugin installed, a game subdomain gets both the address record and the SRV
     * record (see PairedRecords). Every plugin's classes can be loaded by boot (Pelican registers them all first),
     * but the plugin's Cloudflare client may not exist yet: plugins with the same load order boot in install order.
     * So only the class is checked here, and the client when a record is actually written.
     */
    public function boot(): void
    {
        if (!class_exists(SubdomainService::class)) {
            return;
        }

        $this->app->bind(SubdomainService::class, PairedSubdomainService::class);

        // The record type comes from the egg now, so the plugin's "Record type" field and list column are hidden on
        // both the server's Subdomains page and the admin server page.
        $subdomainPage = fn ($livewire): bool => $livewire instanceof ListSubdomains || $livewire instanceof SubdomainRelationManager;
        Select::configureUsing(function (Select $select) use ($subdomainPage): void {
            if ($select->getName() === 'record_type') {
                $select->hidden($subdomainPage);
            }
        });
        TextColumn::configureUsing(function (TextColumn $column) use ($subdomainPage): void {
            if ($column->getName() === 'record_type') {
                $column->hidden($subdomainPage);
            }
        });

        // Each domain shows where it points (the server's address and port). The plugin's table has no hook for
        // extra columns, so it goes under the name (its column is called "label"); other tables are left alone.
        TextColumn::configureUsing(function (TextColumn $column): void {
            if ($column->getName() !== 'label') {
                return;
            }

            $column->description(function ($record): ?string {
                $allocation = $record instanceof Subdomain ? $record->server?->allocation : null;

                return $allocation ? ($record->server->node->subdomain_use_alias && $allocation->ip_alias ? $allocation->ip_alias : $allocation->ip) . ':' . $allocation->port : null;
            });
        });

        Subdomain::deleted(function (Subdomain $subdomain): void {
            try {
                app(PairedRecords::class)->remove($subdomain);
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        // A new primary port (the owner can pick another allocation) would leave both records pointing at the old
        // one, in the plugin too; saving each subdomain again writes both with the new address and port.
        Server::updated(function (Server $server): void {
            if (!$server->wasChanged('allocation_id') || !Http::hasMacro('cloudflare')) {
                return;
            }

            foreach ($server->subdomains as $subdomain) { // @phpstan-ignore property.notFound
                try {
                    app(SubdomainService::class)->handle([], $subdomain);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        });
    }
}
