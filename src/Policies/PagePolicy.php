<?php

namespace WindingDuke77\DutcStatus\Policies;

use App\Models\User;
use App\Policies\DefaultAdminPolicies;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Models\Page;

/**
 * Laravel finds this policy for the Page model by name. Admins need the "<action> dutc_status" permissions (Admin, Roles);
 * people may change their own pages. Listing and making pages is decided by each panel's resource.
 */
class PagePolicy
{
    use DefaultAdminPolicies { view as private roleAllowsView; update as private roleAllowsUpdate; delete as private roleAllowsDelete; }

    protected string $modelName = 'dutc_status';

    public function view(User $user, Page $page): bool
    {
        return $this->roleAllowsView($user, $page) || Access::owns($user, $page);
    }

    public function update(User $user, Page $page): bool
    {
        return $this->roleAllowsUpdate($user, $page) || Access::owns($user, $page);
    }

    /** The main page is turned off in the settings, not deleted. */
    public function delete(User $user, Page $page): bool
    {
        return !$page->isMain() && ($this->roleAllowsDelete($user, $page) || Access::owns($user, $page));
    }
}
