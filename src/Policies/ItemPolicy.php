<?php

namespace WindingDuke77\DutcStatus\Policies;

use App\Models\User;
use App\Policies\DefaultAdminPolicies;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Models\Item;

/**
 * Laravel finds this policy for the Item model by name. Admins need the "<action> dutc_status" permissions; people may
 * change the rows of their own pages. Adding a row is decided by each Add button (ItemsRelationManager).
 */
class ItemPolicy
{
    use DefaultAdminPolicies { update as private roleAllowsUpdate; delete as private roleAllowsDelete; }

    protected string $modelName = 'dutc_status';

    public function update(User $user, Item $item): bool
    {
        return $this->roleAllowsUpdate($user, $item) || Access::owns($user, $item->page);
    }

    public function delete(User $user, Item $item): bool
    {
        return $this->roleAllowsDelete($user, $item) || Access::owns($user, $item->page);
    }
}
