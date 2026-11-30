<?php

namespace WindingDuke77\DutcAdmin\Policies;

use App\Policies\DefaultAdminPolicies;

/** Laravel finds this policy for the Package model by name; the "<action> dutc_package" permissions are set per role in Admin, Roles. */
class PackagePolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'dutc_package';
}
