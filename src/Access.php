<?php

namespace WindingDuke77\DutcStatus;

use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use WindingDuke77\DutcStatus\Models\Item;
use WindingDuke77\DutcStatus\Models\Page;
use WindingDuke77\DutcStatus\Models\Person;

/**
 * Who may have pages, how many, and which servers may go on them. The servers are read from the owner and the subusers'
 * saved permissions, not with can(): that says yes to any admin, and an admin's page must not show other people's servers.
 */
final class Access
{
    /** The subuser permission, registered in the provider. */
    public const SHOW = 'dutc_status.show';

    public const WHO = ['nobody' => 'Nobody', 'roles' => 'People with the roles chosen below', 'everyone' => 'Everyone with an account'];

    /** The admin's choice for this person first, then the panel's setting. */
    public static function mayHave(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        $allowed = Person::query()->find($user->id)?->allowed;

        return $allowed ?? match (config('dutc-status.who')) {
            'everyone' => true,
            'roles' => $user->roles->pluck('id')->intersect(config('dutc-status.roles', []))->isNotEmpty(),
            default => false,
        };
    }

    /** @return array{pages: int, servers: int} */
    public static function limits(User $user): array
    {
        $person = Person::query()->find($user->id);

        return ['pages' => $person->pages ?? (int) config('dutc-status.pages'), 'servers' => $person->servers ?? (int) config('dutc-status.servers')];
    }

    public static function mayAdd(?User $user): bool
    {
        return self::mayHave($user) && Page::query()->where('user_id', $user->id)->count() < self::limits($user)['pages'];
    }

    /** Their own page, while they may have pages. An admin's role is looked at by the policies. */
    public static function owns(?User $user, ?Page $page): bool
    {
        return $user !== null && $page !== null && !$page->isMain() && $page->user_id === $user->id && self::mayHave($user);
    }

    /**
     * Servers this person owns, and those where they are a subuser with the permission.
     *
     * @return list<int>
     */
    public static function servers(User $user, string $permission = self::SHOW): array
    {
        $shared = Subuser::query()->where('user_id', $user->id)->get(['server_id', 'permissions'])
            ->filter(fn (Subuser $subuser) => in_array($permission, (array) $subuser->permissions, true))->pluck('server_id');

        return Server::query()->where('owner_id', $user->id)->pluck('id')->merge($shared)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** The admin can ask for a PIN on every person's page. */
    public static function pinForced(Page $page): bool
    {
        return !$page->isMain() && (bool) config('dutc-status.force_pin');
    }

    public static function locked(Page $page): bool
    {
        return $page->locked || self::pinForced($page);
    }

    /**
     * Once a minute, before people's pages are read: a server its owner may no longer show leaves their page, and shown rows
     * over the owner's limit are hidden. Returns the pages to read.
     *
     * @return list<int>
     */
    public static function tidy(): array
    {
        $served = [];
        foreach (Page::query()->whereNotNull('user_id')->where('disabled', false)->with('user')->get()->groupBy('user_id') as $pages) {
            $owner = $pages->first()->user;
            if (!self::mayHave($owner)) {
                continue;
            }
            $allowed = self::servers($owner);
            $limit = self::limits($owner)['servers'];
            foreach ($pages as $page) {
                $gone = $page->items()->where('kind', 'server')->where(fn ($query) => $query->whereNull('server_id')->orWhereNotIn('server_id', $allowed))->delete();
                $over = $page->items()->where('shown', true)->orderBy('sort')->orderBy('id')->pluck('id')->slice($limit);
                if ($over->isNotEmpty()) {
                    Item::query()->whereKey($over->all())->update(['shown' => false]);
                }
                if ($gone || $over->isNotEmpty()) {
                    $page->forget();
                }
                $served[] = $page->id;
            }
        }

        return $served;
    }
}
