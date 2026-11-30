<?php

namespace WindingDuke77\DutcAdmin\Policies;

use App\Policies\DefaultAdminPolicies;

/** Laravel finds this policy for the Location model by name; the "<action> dutc_location" permissions are set per role in Admin, Roles. */
class LocationPolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'dutc_location';
}
