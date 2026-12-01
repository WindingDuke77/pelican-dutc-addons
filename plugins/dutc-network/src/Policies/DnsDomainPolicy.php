<?php

namespace WindingDuke77\DutcNetwork\Policies;

use App\Policies\DefaultAdminPolicies;

/** Laravel finds this policy for the DnsDomain model by name; domains share the "<action> dutc_subdomain" role permissions. */
class DnsDomainPolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'dutc_subdomain';
}
