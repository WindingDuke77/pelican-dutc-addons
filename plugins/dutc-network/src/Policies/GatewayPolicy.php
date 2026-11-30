<?php

namespace WindingDuke77\DutcNetwork\Policies;

use App\Policies\DefaultAdminPolicies;

/** Laravel finds this policy for the Gateway model by name; the "<action> dutc_gateway" permissions are set per role in Admin, Roles. */
class GatewayPolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'dutc_gateway';
}
