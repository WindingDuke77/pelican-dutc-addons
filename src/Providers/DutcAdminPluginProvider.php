<?php

namespace WindingDuke77\DutcAdmin\Providers;

use App\Models\Role;
use Illuminate\Support\ServiceProvider;

class DutcAdminPluginProvider extends ServiceProvider
{
    public function register(): void
    {
        Role::registerCustomDefaultPermissions('dutc_location');
    }
}
