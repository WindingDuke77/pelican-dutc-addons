<?php

namespace WindingDuke77\DutcPanel\Policies;

use App\Policies\DefaultAdminPolicies;

/** Laravel finds this policy for the Email model by name; the "<action> dutc_email" permissions are set per role in Admin, Roles. */
class EmailPolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'dutc_email';
}
