<?php

namespace WindingDuke77\DutcStatus\Policies;

use App\Models\User;
use App\Policies\DefaultAdminPolicies;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Models\Post;

/**
 * Laravel finds this policy for the Post model by name. Admins need the "<action> dutc_status" permissions; people may
 * write on their own pages. Writing a new one is decided by the New button (PostsRelationManager).
 */
class PostPolicy
{
    use DefaultAdminPolicies { update as private roleAllowsUpdate; delete as private roleAllowsDelete; }

    protected string $modelName = 'dutc_status';

    public function update(User $user, Post $post): bool
    {
        return $this->roleAllowsUpdate($user, $post) || Access::owns($user, $post->page);
    }

    public function delete(User $user, Post $post): bool
    {
        return $this->roleAllowsDelete($user, $post) || Access::owns($user, $post->page);
    }
}
