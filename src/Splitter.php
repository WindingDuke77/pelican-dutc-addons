<?php

namespace WindingDuke77\DutcServers;

use App\Enums\ServerResourceType;
use App\Exceptions\DisplayException;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Servers\ServerCreationService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use WindingDuke77\DutcServers\Models\Split;

/**
 * Server Splitter: a new server made from part of another's memory, disk and CPU, on the same node and for the same
 * owner, which gives it all back when deleted.
 */
final class Splitter
{
    private const LABELS = ['memory' => ['memory', ' MiB'], 'disk' => ['disk', ' MiB'], 'cpu' => ['CPU', '%']];

    /**
     * Checks a split and works out the new limits. Unlimited (0) memory or disk cannot be split by amount. Unlimited
     * CPU is shared: the new server gets unlimited CPU too and nothing is taken.
     *
     * @param  array{memory: int, disk: int, cpu: int}  $parent  its limits now
     * @param  array{memory: int, disk: int, cpu: int}  $take  what the new server asks for
     * @param  array{memory: int, disk: int, cpu: int}  $min  the least each server keeps
     * @return array{parent: array{memory: int, disk: int, cpu: int}, child: array{memory: int, disk: int, cpu: int}}|string the new limits, or why not
     */
    public static function plan(array $parent, array $take, array $min): array|string
    {
        if ($parent['memory'] <= 0 || $parent['disk'] <= 0) {
            return 'This server has unlimited memory or disk, and an unlimited amount cannot be split. Ask an admin to give it limits first.';
        }

        $child = $parent['cpu'] <= 0 ? ['cpu' => 0] + $take : $take;

        foreach (self::LABELS as $key => [$label, $unit]) {
            if ($key === 'cpu' && $parent['cpu'] <= 0) {
                continue;
            }

            // Never below 1: a limit of 0 would make the server unlimited.
            $floor = max(1, $min[$key]);
            if ($parent[$key] < 2 * $floor) {
                return "This server has too little {$label} to split: both servers need at least {$floor}{$unit}.";
            }
            if ($take[$key] < $floor) {
                return "The new server needs at least {$floor}{$unit} of {$label}.";
            }
            if ($parent[$key] - $take[$key] < $floor) {
                return "This server must keep at least {$floor}{$unit} of {$label}, so you can move at most " . ($parent[$key] - $floor) . "{$unit}.";
            }
        }

        return [
            'parent' => ['memory' => $parent['memory'] - $child['memory'], 'disk' => $parent['disk'] - $child['disk'], 'cpu' => $parent['cpu'] - $child['cpu']],
            'child' => ['memory' => $child['memory'], 'disk' => $child['disk'], 'cpu' => $child['cpu']],
        ];
    }

    /** @return array{memory: int, disk: int, cpu: int} */
    public static function minimums(): array
    {
        $config = config('dutc-servers.splitter');

        return ['memory' => max(1, (int) $config['min_memory']), 'disk' => max(1, (int) $config['min_disk']), 'cpu' => max(1, (int) $config['min_cpu'])];
    }

    /** @return array<int, string> eggs a split server may use, id => name */
    public static function eggs(): array
    {
        $ids = config('dutc-servers.splitter.eggs', []);

        return Egg::query()->when($ids, fn ($query) => $query->whereIn('id', $ids))->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Why this server cannot be split at all right now, or null. */
    public static function blocker(Server $server): ?string
    {
        $max = max(1, (int) config('dutc-servers.splitter.max_children'));

        return match (true) {
            !config('dutc-servers.splitter.enabled') => 'Server splitting is turned off.',
            // Deleting a middle server would give its full share back while its own split server keeps part of it.
            Split::query()->where('child_id', $server->id)->exists() => 'This server was split from another server, so it cannot be split again.',
            $server->memory <= 0 || $server->disk <= 0 => 'This server has unlimited memory or disk, and an unlimited amount cannot be split. Ask an admin to give it limits first.',
            $server->isInConflictState() => 'This server is installing, suspended, restoring a backup or moving, so it cannot be split right now.',
            Split::query()->where('parent_id', $server->id)->count() >= $max => "This server already has the most split servers allowed ({$max}).",
            default => null,
        };
    }

    /**
     * @param  array{name: string, egg_id: int|string, memory: int|string, disk: int|string, cpu?: int|string|null}  $data
     *
     * @throws DisplayException when the split is not allowed; nothing has changed then
     */
    public function split(Server $parent, array $data, User $user): Server
    {
        if ($problem = self::blocker($parent)) {
            throw new DisplayException($problem);
        }

        $egg = array_key_exists((int) $data['egg_id'], self::eggs()) ? Egg::query()->with('variables')->find((int) $data['egg_id']) : null;
        $name = trim((string) $data['name']);
        if (!$egg || $name === '' || mb_strlen($name) > 191) {
            throw new DisplayException($egg ? 'Give the new server a name of up to 191 characters.' : 'That game is not one a split server may use.');
        }

        $before = ['memory' => (int) $parent->memory, 'disk' => (int) $parent->disk, 'cpu' => (int) $parent->cpu];
        $plan = self::plan($before, ['memory' => (int) $data['memory'], 'disk' => (int) $data['disk'], 'cpu' => (int) ($data['cpu'] ?? 0)], self::minimums());
        if (is_string($plan)) {
            throw new DisplayException($plan);
        }

        // 0 when the node did not answer; the limit then simply applies from the next start.
        $used = ServerResourceType::Disk->getResourceAmount($parent);
        if ($used > $plan['parent']['disk'] * 1048576) {
            throw new DisplayException('This server already uses ' . convert_bytes_to_readable($used) . ' of disk, more than it would keep. Free some space or move less disk.');
        }

        // One of this server's spare ports first, else a free one on its node.
        $allocation = Allocation::query()->where('server_id', $parent->id)->where('id', '!=', $parent->allocation_id)->orderBy('port')->first()
            ?? Allocation::query()->where('node_id', $parent->node_id)->whereNull('server_id')->orderBy('port')->first()
            ?? throw new DisplayException('There is no free port for the new server. Ask an admin to add ports to this node.');
        $spare = $allocation->server_id === $parent->id;

        $environment = $egg->variables->mapWithKeys(fn ($variable) => [$variable->env_variable => $variable->default_value])->all();
        // Paper's download service refuses requests without a user agent naming who is asking.
        if (array_key_exists('USER_AGENT', $environment) && blank($environment['USER_AGENT'])) {
            $environment['USER_AGENT'] = config('app.name') . '/' . config('app.version') . ' (' . config('app.url') . ')';
        }

        $child = app(ServerCreationService::class)->handle([
            'name' => $name,
            'description' => "Split from {$parent->name}",
            'owner_id' => $parent->owner_id,
            'egg_id' => $egg->id,
            'node_id' => $parent->node_id,
            'allocation_id' => $allocation->id,
            ...$plan['child'],
            'swap' => 0,
            'io' => $parent->io,
            'oom_killer' => (bool) $parent->oom_killer,
            'environment' => $environment,
            'database_limit' => 0,
            'allocation_limit' => 0,
            'backup_limit' => 0,
            'skip_scripts' => false,
            'start_on_completion' => false,
        ], beforeDaemon: function (Server $child) use ($parent, $allocation, $spare, $before, $plan, $user): void {
            if ($spare) {
                Allocation::query()->whereKey($allocation->id)->where('server_id', $parent->id)->update(['server_id' => $child->id, 'is_locked' => true]);
            }

            // Checked again inside the creation transaction: if the port was taken or the server changed since the
            // form was sent, this throws and nothing is kept.
            $ported = Allocation::query()->whereKey($allocation->id)->where('server_id', $child->id)->exists();
            $taken = Server::query()->whereKey($parent->id)->where($before)->update($plan['parent']);
            if (!$ported || $taken !== 1) {
                throw new DisplayException('This server changed while it was being split, so nothing was changed. Try again.');
            }

            Split::query()->create(['parent_id' => $parent->id, 'child_id' => $child->id, ...$plan['child'], 'allocation_id' => $spare ? $allocation->id : null]);

            // A subuser who splits keeps the same access to the new server (its owner is the parent's owner).
            $subuser = $parent->subusers()->where('user_id', $user->id)->first();
            if ($subuser) {
                $child->subusers()->create(['user_id' => $user->id, 'permissions' => $subuser->permissions]);
            }
        });

        self::sync($parent->id);

        return $child;
    }

    /** Runs as a split server is deleted (by its owner, an admin, or a failed creation), inside the deletion. */
    public static function giveBack(Server $child): void
    {
        $split = Split::query()->where('child_id', $child->id)->first();
        $parent = $split ? Server::query()->find($split->parent_id) : null;
        if (!$split || !$parent) {
            return;
        }

        foreach (['memory', 'disk', 'cpu'] as $key) {
            // A parent an admin has since made unlimited stays unlimited.
            if ($split->$key > 0) {
                Server::query()->whereKey($parent->id)->where($key, '>', 0)->increment($key, $split->$key);
            }
        }

        // Pelican has released the child's ports by now; a spare port of the parent's goes back if still free.
        if ($split->allocation_id) {
            Allocation::query()->whereKey($split->allocation_id)->where('node_id', $parent->node_id)->whereNull('server_id')->update(['server_id' => $parent->id]);
        }

        $split->delete();

        // The node reads the new limits from the panel, so only after the deletion is saved.
        DB::afterCommit(fn () => self::sync($parent->id));
    }

    private static function sync(int $serverId): void
    {
        $server = Server::query()->find($serverId);
        if (!$server) {
            return;
        }

        // As in Pelican's BuildModificationService: the node also reads the limits when the server next starts.
        try {
            app(DaemonServerRepository::class)->setServer($server)->sync();
        } catch (ConnectionException $exception) {
            logger()->warning($exception, ['server_id' => $server->id]);
        }
    }
}
