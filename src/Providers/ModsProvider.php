<?php

namespace WindingDuke77\DutcGames\Providers;

use App\Models\Role;
use Illuminate\Support\ServiceProvider;

class ModsProvider extends ServiceProvider
{
    public function register(): void
    {
        // Admin, Mods: viewList, view, create, update and delete, given to roles in Admin, Roles.
        Role::registerCustomDefaultPermissions('dutc_mod');
    }
}
