<?php

namespace WindingDuke77\DutcAdmin\Policies;

use App\Policies\DefaultAdminPolicies;

/** Laravel finds this policy for the SwitchGroup model by name; the "<action> dutc_switch_group" permissions are set per role in Admin, Roles. */
class SwitchGroupPolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'dutc_switch_group';
}
