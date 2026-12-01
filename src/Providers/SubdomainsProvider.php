<?php

namespace WindingDuke77\DutcNetwork\Providers;

use App\Filament\Admin\Resources\Servers\ServerResource;
use App\Models\Allocation;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcNetwork\Filament\Admin\Resources\Servers\SubdomainsRelationManager;
use WindingDuke77\DutcNetwork\Models\GameSubdomain;
use WindingDuke77\DutcNetwork\Subdomains\GameSubdomains;

use function Illuminate\Support\defer;

/** Game subdomains (Admin, Subdomains and each server's Subdomains page), unless turned off in the settings. */
class SubdomainsProvider extends ServiceProvider
{
    public function register(): void
    {
        if (!config('dutc-network.subdomains')) {
            return;
        }

        // viewList, view, create, update and delete in Admin, Roles; owners always, subusers on the server's Users page.
        Role::registerCustomDefaultPermissions('dutc_subdomain');
        Subuser::registerCustomPermissions('dutc_subdomain', ['read', 'create', 'update', 'delete'], 'dutc-network::permissions', 'tabler-world-www');

        // A Subdomains tab on each server's admin page, with the server's limit.
        ServerResource::registerCustomRelations(SubdomainsRelationManager::class);
    }

    public function boot(): void
    {
        if (!config('dutc-network.subdomains')) {
            return;
        }

        Server::resolveRelationUsing('dutcSubdomains', fn (Server $server) => $server->hasMany(GameSubdomain::class, 'server_id'));

        // A deleted server's records go too (its rows go with it through the foreign key).
        Server::deleting(function (Server $server): void {
            foreach (GameSubdomain::query()->where('server_id', $server->id)->get() as $subdomain) {
                app(GameSubdomains::class)->delete($subdomain, quietly: true);
            }
        });

        // A new primary port, node or egg, or a changed address or port, changes what the records should say.
        Server::updated(function (Server $server): void {
            if ($server->wasChanged(['allocation_id', 'node_id', 'egg_id'])) {
                $this->resync([$server->id]);
            }
        });
        Allocation::updated(function (Allocation $allocation): void {
            if ($allocation->wasChanged(['server_id', 'ip', 'ip_alias', 'port'])) {
                $this->resync([$allocation->server_id, $allocation->getOriginal('server_id')]);
            }
        });
    }

    /** After the request (or job) has finished, so the change is committed and Cloudflare never holds up the page. */
    private function resync(array $serverIds): void
    {
        foreach (array_unique(array_filter($serverIds)) as $id) {
            defer(fn () => app(GameSubdomains::class)->resync([$id]), "dutc-network-subdomains-$id");
        }
    }
}
