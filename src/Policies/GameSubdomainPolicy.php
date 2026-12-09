<?php

namespace WindingDuke77\DutcNetwork\Policies;

use App\Models\Server;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use WindingDuke77\DutcNetwork\Models\GameSubdomain;

/**
 * On a server's pages: its owner, admins who may edit it, and subusers given a "dutc_subdomain" permission on it.
 * In the admin area: the "<action> dutc_subdomain" role permissions from Admin, Roles.
 */
class GameSubdomainPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'read', 'viewList');
    }

    public function view(User $user, Model $subdomain): bool
    {
        return $this->can($user, 'read', 'view', $subdomain);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'create', 'create');
    }

    public function update(User $user, Model $subdomain): bool
    {
        return $this->can($user, 'update', 'update', $subdomain);
    }

    public function delete(User $user, Model $subdomain): bool
    {
        return $this->can($user, 'delete', 'delete', $subdomain);
    }

    public function deleteAny(User $user): bool
    {
        return $this->can($user, 'delete', 'delete');
    }

    private function can(User $user, string $subuser, string $admin, ?Model $subdomain = null): bool
    {
        $server = Filament::getTenant();
        if (!$server instanceof Server) {
            return $user->can("$admin dutc_subdomain");
        }

        return self::onServer($subdomain, $server->id) && $user->can("dutc_subdomain.$subuser", $server);
    }

    /** Only this server's own subdomains: never another server's, whatever the user may do on this one. */
    public static function onServer(?Model $subdomain, int $serverId): bool
    {
        return !$subdomain instanceof GameSubdomain || $subdomain->server_id === $serverId;
    }
}
