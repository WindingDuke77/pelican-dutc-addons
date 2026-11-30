<?php

namespace WindingDuke77\DutcGames\Policies;

use App\Policies\DefaultAdminPolicies;

/** Laravel finds this policy for the LibraryMod model by name; the "<action> dutc_mod" permissions are set per role in Admin, Roles. */
class LibraryModPolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'dutc_mod';
}
