<?php

namespace WindingDuke77\DutcNetwork\Policies;

use App\Models\User;
use Filament\Facades\Filament;
use WindingDuke77\DutcNetwork\Models\CustomDomain;

/** Server owners, admins who may edit the server, and subusers given a "dutc_domain" permission on it. */
class CustomDomainPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('dutc_domain.read', Filament::getTenant());
    }

    public function view(User $user, CustomDomain $domain): bool
    {
        return $this->allows($user, $domain, 'read');
    }

    public function create(User $user): bool
    {
        return $user->can('dutc_domain.create', Filament::getTenant());
    }

    public function update(User $user, CustomDomain $domain): bool
    {
        return $this->allows($user, $domain, 'update');
    }

    public function delete(User $user, CustomDomain $domain): bool
    {
        return $this->allows($user, $domain, 'delete');
    }

    private function allows(User $user, CustomDomain $domain, string $permission): bool
    {
        return $domain->server_id === Filament::getTenant()?->getKey() && $user->can("dutc_domain.$permission", $domain->server);
    }
}
