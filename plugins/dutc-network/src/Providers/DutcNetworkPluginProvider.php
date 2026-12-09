<?php

namespace WindingDuke77\DutcNetwork\Providers;

use App\Models\Allocation;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcNetwork\Models\CustomDomain;
use WindingDuke77\DutcNetwork\Models\Gateway;
use WindingDuke77\DutcNetwork\Services\Caddy;
use WindingDuke77\DutcNetwork\Services\FirewallCheck;

use function Illuminate\Support\defer;

class DutcNetworkPluginProvider extends ServiceProvider
{
    public function register(): void
    {
        // viewList, view, create, update and delete for each, given to roles in Admin, Roles (Root Admin has all).
        Role::registerCustomDefaultPermissions('dutc_gateway');
        Role::registerCustomDefaultPermissions('dutc_firewall');

        // Server owners always have these; subusers get them on the server's Users page.
        Subuser::registerCustomPermissions('dutc_domain', ['read', 'create', 'update', 'delete'], 'dutc-network::permissions', 'tabler-world-www');
    }

    public function boot(): void
    {
        if (config('dutc-network.firewall')) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                // The lock lapses after an hour, so a killed run cannot stop the check for a day.
                $schedule->call(fn () => app(FirewallCheck::class)->run())->hourly()->name('dutc-network-firewall')->withoutOverlapping(60);
            });
        }

        // Central Gateways and Custom Domains, unless turned off in Admin, Plugins, DUTC Network, Settings.
        if (!config('dutc-network.gateways')) {
            return;
        }

        Server::resolveRelationUsing('dutcNetworkDomains', fn (Server $server) => $server->hasMany(CustomDomain::class, 'server_id'));

        // A transfer, a new primary port or a port moved between servers changes where a domain points.
        Server::updated(function (Server $server): void {
            if ($server->wasChanged(['node_id', 'allocation_id'])) {
                $this->pushFor([$server->id]);
            }
        });
        Allocation::updated(function (Allocation $allocation): void {
            if ($allocation->wasChanged(['server_id', 'ip', 'port'])) {
                $this->pushFor([$allocation->server_id, $allocation->getOriginal('server_id')]);
            }
        });
        Server::deleting(function (Server $server): void {
            $this->pushFor([$server->id]);
            CustomDomain::query()->where('server_id', $server->id)->delete();
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // The lock lapses after 15 minutes, so a killed run cannot stop the resync for a day.
            $schedule->call(fn () => app(Caddy::class)->resync())->everyTenMinutes()->name('dutc-network-resync')->withoutOverlapping(15);
        });
    }

    /**
     * Pushes every gateway that serves one of these servers once the request (or job, or command) has finished, so
     * the change is committed and a slow Caddy never holds up Wings or the page. One push per gateway per request.
     *
     * @param  array<int|null>  $serverIds
     */
    private function pushFor(array $serverIds): void
    {
        $gatewayIds = CustomDomain::query()->whereIn('server_id', array_filter($serverIds))->distinct()->pluck('gateway_id');

        foreach ($gatewayIds as $id) {
            defer(function () use ($id): void {
                if ($gateway = Gateway::query()->find($id)) {
                    app(Caddy::class)->push($gateway);
                }
            }, "dutc-network-push-$id");
        }
    }
}
