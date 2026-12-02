<?php

namespace WindingDuke77\DutcGames\Policies;

use App\Models\User;
use App\Policies\DefaultAdminPolicies;
use Illuminate\Database\Eloquent\Model;

/** Laravel finds this policy for the LibraryMod model by name; the "<action> dutc_mod" permissions are set per role in Admin, Roles. */
class LibraryModPolicy
{
    use DefaultAdminPolicies {
        create as private createMod;
        update as private updateMod;
        replicate as private replicateMod;
    }

    protected string $modelName = 'dutc_mod';

    // A mod's bash script runs on the nodes like an egg's install script, so writing one needs the same trust.
    private const EGG = 'update egg';

    public function create(User $user): bool
    {
        return $user->can(self::EGG) && $this->createMod($user);
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can(self::EGG) && $this->updateMod($user, $model);
    }

    public function replicate(User $user, Model $model): bool
    {
        return $user->can(self::EGG) && $this->replicateMod($user, $model);
    }
}
