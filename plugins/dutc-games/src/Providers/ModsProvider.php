<?php

namespace WindingDuke77\DutcGames\Providers;

use App\Enums\ServerState;
use App\Http\Controllers\Api\Remote\Servers\ServerInstallController;
use App\Models\Role;
use App\Models\Server;
use Illuminate\Support\ServiceProvider;
use WindingDuke77\DutcGames\Http\ModInstallController;
use WindingDuke77\DutcGames\Models\Run;
use WindingDuke77\DutcGames\Services\ModRunner;

class ModsProvider extends ServiceProvider
{
    public function register(): void
    {
        // Admin, Mods: viewList, view, create, update and delete, given to roles in Admin, Roles.
        Role::registerCustomDefaultPermissions('dutc_mod');

        $this->app->bind(ServerInstallController::class, ModInstallController::class);
    }

    public function boot(): void
    {
        // A real install or reinstall must get the egg's script, so a mod run still waiting (the node lost it) is dropped
        // first. ModRunner itself sets this status without a model event.
        Server::saved(function (Server $server): void {
            if ($server->wasChanged('status') && $server->status === ServerState::Installing) {
                Run::query()->where('server_id', $server->id)->where('kind', ModRunner::KIND)->where('status', 'running')->update(['status' => 'failed', 'error' => 'dropped']);
            }
        });
    }
}
