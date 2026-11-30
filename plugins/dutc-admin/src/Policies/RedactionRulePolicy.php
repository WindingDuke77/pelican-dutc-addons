<?php

namespace WindingDuke77\DutcAdmin\Policies;

use App\Policies\DefaultAdminPolicies;

/** Laravel finds this policy for the RedactionRule model by name; the "<action> dutc_redaction_rule" permissions are set per role in Admin, Roles. */
class RedactionRulePolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'dutc_redaction_rule';
}
