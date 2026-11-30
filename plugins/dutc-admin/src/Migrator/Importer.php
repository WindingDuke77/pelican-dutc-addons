<?php

namespace WindingDuke77\DutcAdmin\Migrator;

use App\Enums\EggFormat;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\ServerVariable;
use App\Models\User;
use App\Services\Eggs\Sharing\EggImporterService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcAdmin\Models\Location;

/**
 * Brings users, locations, nodes, allocations, eggs and servers from a dutc-export.php file into this panel.
 * Nothing is sent to Wings: servers keep their uuid, so once a node's Wings is pointed at this panel it finds the
 * files it already has. Anything already here (same email, node address, server uuid) is reused or skipped.
 * shortcut: subusers, databases, backups and schedules are not moved; add them if people ask.
 */
final class Importer
{
    /** @var array<string, int> */
    private array $counts = [];

    /** @var string[] */
    private array $warnings = [];

    /** @return array<string, mixed> the file's data, or an exception saying what is wrong with it */
    public static function read(string $json): array
    {
        $data = json_decode($json, true);

        if (!is_array($data) || ($data['format'] ?? null) !== 'dutc-migrator' || (int) ($data['version'] ?? 0) !== 1) {
            throw new RuntimeException('This is not a file made by dutc-export.php.');
        }

        foreach (['users', 'locations', 'nodes', 'allocations', 'eggs', 'servers'] as $key) {
            if (!is_array($data[$key] ?? null)) {
                throw new RuntimeException("The file has no $key list.");
            }
        }

        return $data;
    }

    /**
     * The egg each exported egg should become: an egg here with the same uuid or name, else "import" when the
     * file carries the egg itself, else null (its servers are skipped).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, int|string|null>
     */
    public static function suggestEggs(array $data): array
    {
        $byUuid = Egg::query()->whereNotNull('uuid')->pluck('id', 'uuid');
        $byName = Egg::query()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);

        return collect($data['eggs'])->mapWithKeys(fn (array $egg) => [(int) $egg['id'] => $byUuid[$egg['uuid'] ?? ''] ?? $byName[mb_strtolower($egg['name'])] ?? (filled($egg['export'] ?? null) ? 'import' : null)])->all();
    }

    /** @param array<string, mixed> $data @return array<string, int> what the file holds and what is already here */
    public static function preview(array $data): array
    {
        $emails = User::query()->pluck('email')->map(fn ($e) => mb_strtolower($e))->flip();
        $fqdns = Node::query()->pluck('fqdn')->map(fn ($f) => mb_strtolower($f))->flip();
        $uuids = Server::query()->pluck('uuid')->flip();

        return [
            'users' => count($data['users']),
            'users already here' => collect($data['users'])->filter(fn ($u) => $emails->has(mb_strtolower($u['email'])))->count(),
            'locations' => count($data['locations']),
            'nodes' => count($data['nodes']),
            'nodes already here' => collect($data['nodes'])->filter(fn ($n) => $fqdns->has(mb_strtolower($n['fqdn'])))->count(),
            'eggs' => count($data['eggs']),
            'servers' => count($data['servers']),
            'servers already here' => collect($data['servers'])->filter(fn ($s) => $uuids->has($s['uuid']))->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int|string, int|string|null>  $eggChoices  exported egg id => egg id here, "import" or null
     * @return array{counts: array<string, int>, warnings: string[]}
     */
    public function run(array $data, array $eggChoices, bool $dryRun): array
    {
        try {
            DB::transaction(function () use ($data, $eggChoices, $dryRun) {
                $users = $this->users($data['users']);
                $locations = $this->locations($data['locations']);
                $nodes = $this->nodes($data['nodes'], $locations);
                $allocations = $this->allocations($data['allocations'], $nodes);
                $eggs = $this->eggs($data['eggs'], $eggChoices, $dryRun);
                $this->servers($data['servers'], $data['allocations'], $users, $nodes, $allocations, $eggs);

                if ($dryRun) {
                    throw new DryRunFinished();
                }
            });
        } catch (DryRunFinished) {
            // Everything above is rolled back.
        }

        return ['counts' => $this->counts, 'warnings' => $this->warnings];
    }

    /** @param list<array<string, mixed>> $rows @return array<int, int> */
    private function users(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $existing = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($row['email'])])->first();
            if ($existing) {
                $map[(int) $row['id']] = $existing->id;
                $this->count('users reused');

                continue;
            }

            $username = $row['username'];
            if (User::query()->where('username', $username)->exists()) {
                $username = Str::limit($username, 180, '') . '-' . Str::lower(Str::random(4));
                $this->warnings[] = "Username {$row['username']} was taken here, so that user is now {$username}.";
            }

            $user = new User();
            // The password hash is kept, so people sign in with the password they already use.
            $user->forceFill([
                'uuid' => filled($row['uuid'] ?? null) && !User::query()->where('uuid', $row['uuid'])->exists() ? $row['uuid'] : (string) Str::uuid(),
                'username' => $username,
                'email' => $row['email'],
                'password' => $row['password'],
                'language' => $row['language'] ?: 'en',
                'external_id' => filled($row['external_id'] ?? null) && !User::query()->where('external_id', $row['external_id'])->exists() ? $row['external_id'] : null,
            ])->save();

            if ($row['root_admin'] ?? false) {
                $user->syncRoles(Role::getRootAdmin());
            }

            $map[(int) $row['id']] = $user->id;
            $this->count('users created');
        }

        return $map;
    }

    /** @param list<array<string, mixed>> $rows @return array<int, Location> */
    private function locations(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $location = Location::query()->firstOrCreate(['short' => Str::limit(Str::slug($row['short']) ?: 'location-' . $row['id'], 60, '')], ['description' => $row['description'] ?? null]);
            $this->count($location->wasRecentlyCreated ? 'locations created' : 'locations reused');
            $map[(int) $row['id']] = $location;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, Location>  $locations
     * @return array<int, int>
     */
    private function nodes(array $rows, array $locations): array
    {
        $map = [];
        foreach ($rows as $row) {
            $existing = Node::query()->whereRaw('lower(fqdn) = ?', [mb_strtolower($row['fqdn'])])->first();
            if ($existing) {
                $map[(int) $row['id']] = $existing->id;
                $this->count('nodes reused');

                continue;
            }

            $location = $locations[$row['location_id'] ?? 0] ?? null;
            $node = new Node();
            $node->forceFill([
                'name' => $row['name'],
                'description' => $row['description'],
                'fqdn' => $row['fqdn'],
                'scheme' => in_array($row['scheme'], ['http', 'https'], true) ? $row['scheme'] : 'https',
                'behind_proxy' => $row['behind_proxy'],
                'maintenance_mode' => $row['maintenance_mode'],
                'public' => $row['public'],
                'memory' => $row['memory'],
                'memory_overallocate' => $row['memory_overallocate'],
                'disk' => $row['disk'],
                'disk_overallocate' => $row['disk_overallocate'],
                'cpu' => $row['cpu'],
                'cpu_overallocate' => $row['cpu_overallocate'],
                'upload_size' => $row['upload_size'],
                'daemon_listen' => $row['daemon_listen'],
                'daemon_connect' => $row['daemon_listen'],
                'daemon_sftp' => $row['daemon_sftp'],
                'daemon_base' => $row['daemon_base'] ?: '/var/lib/pelican/volumes',
                'tags' => array_values(array_unique(array_filter([...($row['tags'] ?? []), $location?->short]))),
            ])->save();

            $location?->nodes()->syncWithoutDetaching([$node->id]);
            $map[(int) $row['id']] = $node->id;
            $this->count('nodes created');
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, int>  $nodes
     * @return array<int, int>
     */
    private function allocations(array $rows, array $nodes): array
    {
        $map = [];
        foreach ($rows as $row) {
            $nodeId = $nodes[(int) $row['node_id']] ?? null;
            if (!$nodeId) {
                continue;
            }

            $allocation = Allocation::query()->firstOrCreate(
                ['node_id' => $nodeId, 'ip' => $row['ip'], 'port' => $row['port']],
                ['ip_alias' => $row['ip_alias'], 'notes' => $row['notes']],
            );
            $this->count($allocation->wasRecentlyCreated ? 'ports created' : 'ports reused');
            $map[(int) $row['id']] = $allocation->id;
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int|string, int|string|null>  $choices
     * @return array<int, int|null>
     */
    private function eggs(array $rows, array $choices, bool $dryRun): array
    {
        $map = [];
        foreach ($rows as $row) {
            $choice = $choices[$row['id']] ?? null;

            if ($choice === 'import' && filled($row['export'] ?? null)) {
                if ($dryRun) {
                    // The egg importer also writes icon files, so a test run only counts it.
                    $map[(int) $row['id']] = Egg::query()->value('id');
                    $this->count('eggs to import');

                    continue;
                }

                $content = (string) $row['export'];
                $map[(int) $row['id']] = app(EggImporterService::class)->fromContent($content, str_starts_with(ltrim($content), '{') ? EggFormat::JSON : EggFormat::YAML)->id;
                $this->count('eggs imported');

                continue;
            }

            $map[(int) $row['id']] = is_numeric($choice) && Egg::query()->whereKey((int) $choice)->exists() ? (int) $choice : null;
            $this->count($map[(int) $row['id']] ? 'eggs matched' : 'eggs left out');
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $allocationRows
     * @param  array<int, int>  $users
     * @param  array<int, int>  $nodes
     * @param  array<int, int>  $allocations
     * @param  array<int, int|null>  $eggs
     */
    private function servers(array $rows, array $allocationRows, array $users, array $nodes, array $allocations, array $eggs): void
    {
        $extraPorts = collect($allocationRows)->whereNotNull('server_id')->groupBy('server_id');

        foreach ($rows as $row) {
            $skip = match (true) {
                Server::query()->where('uuid', $row['uuid'])->exists() => 'it is already here',
                !isset($users[$row['owner_id']]) => 'its owner was not in the file',
                !isset($nodes[$row['node_id']]) => 'its node was not in the file',
                !($eggs[$row['egg_id']] ?? null) => 'its egg was left out',
                !isset($allocations[$row['allocation_id']]) => 'its main port was not in the file',
                Allocation::query()->whereKey($allocations[$row['allocation_id']])->whereNotNull('server_id')->exists() => 'its main port is already used by another server here',
                default => null,
            };

            if ($skip) {
                $this->warnings[] = "Server {$row['name']} was skipped: {$skip}.";
                $this->count('servers skipped');

                continue;
            }

            try {
                $this->server($row, $users, $nodes, $allocations, $eggs, $extraPorts->get($row['id'], collect()));
                $this->count('servers created');
            } catch (Throwable $exception) {
                report($exception);
                $this->warnings[] = "Server {$row['name']} was skipped: " . $exception->getMessage();
                $this->count('servers skipped');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, int>  $users
     * @param  array<int, int>  $nodes
     * @param  array<int, int>  $allocations
     * @param  array<int, int|null>  $eggs
     * @param  iterable<array<string, mixed>>  $ports
     */
    private function server(array $row, array $users, array $nodes, array $allocations, array $eggs, iterable $ports): void
    {
        $egg = Egg::query()->with('variables')->findOrFail($eggs[$row['egg_id']]);
        $shortTaken = Server::query()->where('uuid_short', $row['uuid_short'])->exists();

        $server = new Server();
        $server->forceFill([
            'uuid' => $row['uuid'],
            'uuid_short' => !$shortTaken && filled($row['uuid_short']) ? $row['uuid_short'] : substr(str_replace('-', '', (string) Str::uuid()), 0, 8),
            'node_id' => $nodes[$row['node_id']],
            'name' => $row['name'],
            'description' => (string) $row['description'],
            'owner_id' => $users[$row['owner_id']],
            'memory' => $row['memory'],
            'swap' => $row['swap'],
            'disk' => $row['disk'],
            'io' => $row['io'] ?: 500,
            'cpu' => $row['cpu'],
            'threads' => $row['threads'],
            'oom_killer' => $row['oom_killer'],
            'allocation_id' => $allocations[$row['allocation_id']],
            'egg_id' => $egg->id,
            'startup' => $row['startup'],
            'image' => $row['image'],
            'skip_scripts' => $row['skip_scripts'],
            'external_id' => filled($row['external_id']) && !Server::query()->where('external_id', $row['external_id'])->exists() ? $row['external_id'] : null,
            'allocation_limit' => $row['allocation_limit'],
            'database_limit' => $row['database_limit'],
            'backup_limit' => $row['backup_limit'],
            'installed_at' => now(),
        ]);
        // Saved without model events, so no webhooks or plugins react as if a new server were being set up;
        // Pelican's own checks still run.
        $server->validate();
        Server::withoutEvents(fn () => $server->save());

        Allocation::query()->whereIn('id', collect($ports)->map(fn ($p) => $allocations[$p['id']] ?? null)->filter()->push($allocations[$row['allocation_id']]))
            ->whereNull('server_id')->update(['server_id' => $server->id]);

        foreach ($egg->variables as $variable) {
            ServerVariable::query()->create([
                'server_id' => $server->id,
                'variable_id' => $variable->id,
                'variable_value' => (string) ($row['variables'][$variable->env_variable] ?? $variable->default_value ?? ''),
            ]);
        }
    }

    private function count(string $what): void
    {
        $this->counts[$what] = ($this->counts[$what] ?? 0) + 1;
    }
}
