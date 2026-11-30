<?php

namespace WindingDuke77\DutcPanel\Policies;

use App\Policies\DefaultAdminPolicies;

/** Laravel finds this policy for the EmailTemplate model by name; the "<action> dutc_email_template" permissions are set per role in Admin, Roles. */
class EmailTemplatePolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'dutc_email_template';
}
