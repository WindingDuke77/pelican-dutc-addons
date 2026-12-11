<?php

namespace WindingDuke77\DutcStatus;

use App\Models\Node;
use App\Models\Server;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;
use WindingDuke77\DutcStatus\Jobs\Heartbeat;
use WindingDuke77\DutcStatus\Models\Item;
use WindingDuke77\DutcStatus\Models\Page;
use WindingDuke77\DutcStatus\Models\Post;

/** Runs every minute: reads every shown thing once, and writes what it found. Nothing here is done while a visitor waits. */
final class Checker
{
    public const CHECKED = 'dutc-status.checked';

    public const PAUSED = 'dutc-status.paused';

    public const MACHINES = 'dutc-status.machines';

    private const CERTIFICATES = 'dutc-status.certificates';

    private const FIRST = 'dutc-status.first-beat';

    /** The main page gets this many seconds each minute, then people's pages share as many again. */
    private const SECONDS = 25;

    private const REACHED = 'dutc-status.reached';

    private const MAIN_REACHED = 'dutc-status.main-reached';

    /** @var array<int, array{servers: ?array<string, array<string, mixed>>, machine: ?array<string, mixed>, ms: ?int}> */
    private array $nodes = [];

    /** @var array<string, array{state: string, reading: array<string, mixed>}> one server on several pages is asked once */
    private array $servers = [];

    /** @var ?list<int> rows under planned maintenance this minute */
    private ?array $maintenance = null;

    public function run(?int $now = null): void
    {
        $now ??= time();
        $this->nodes = $this->servers = [];
        $this->maintenance = null;
        if (!Schema::hasTable('dutc_status_pages')) {
            return; // The add-on's files are here, but its database step has not run yet.
        }

        // Read before this minute's heartbeat joins the queue, so a queue that has just stopped is noticed.
        $beat = cache()->get(Heartbeat::KEY);
        $busy = cache()->get(Heartbeat::BUSY);
        cache()->add(self::FIRST, $now, 86400 * 365);
        $jobs = Judge::jobs($now, $beat === null ? null : (int) $beat, $busy === null ? null : (int) $busy, (int) cache()->get(self::FIRST, $now));
        Heartbeat::dispatch($now);
        $read = fn (Item $item) => $this->read($item, $jobs);
        try {
            Maintenance::expire($now);
        } catch (Throwable $e) {
            report($e); // Maintenance that cannot end now ends next minute; the checks go on.
        }

        $main = Page::main();
        $items = new Collection();
        if ($main->served()) {
            self::addMissing();
            $items = $this->shown()->where('page_id', $main->id)->get();
            // A time limit, so slow rows cannot make a run outlast its lock. Whoever is not reached in time is first next minute.
            $until = microtime(true) + self::SECONDS;
            $reached = (int) cache()->get(self::MAIN_REACHED, 0);
            [$later, $earlier] = $items->partition(fn (Item $item) => $item->id > $reached);
            $results = [];
            foreach ($later->concat($earlier) as $item) {
                if (microtime(true) > $until) {
                    break;
                }
                $results[$item->id] = $read($item);
                $reached = $item->id;
            }
            cache()->forever(self::MAIN_REACHED, $reached);

            // When nothing at all over the network answers, the panel's own connection is the likely cause.
            $remote = $items->whereIn('kind', ['node', 'files', 'http', 'tcp'])->whereIn('id', array_keys($results));
            if ($remote->count() > 1 && $remote->every(fn (Item $item) => $results[$item->id]['state'] === 'down') && !Probes::online()) {
                cache()->forever(self::PAUSED, true);
                cache()->forever(self::CHECKED, $now);

                return;
            }
            $this->save($items->whereIn('id', array_keys($results)), $results, $now);
        }

        $this->others($read, $now);

        cache()->forever(self::MACHINES, $this->machines($items));
        $this->certificates($items, $now);
        cache()->forget(self::PAUSED);
        cache()->forever(self::CHECKED, $now);
        // Once an hour, whenever a run gets here: a slow run must not skip it for good.
        if (cache()->add('dutc-status.pruned', true, 3600)) {
            History::prune($now);
        }
        try {
            Alerts::run($now);
        } catch (Throwable $e) {
            report($e); // An alert that cannot go out must not stop the checks.
        }
    }

    /** People's pages. Whoever is not reached in time is first next minute. */
    private function others(callable $read, int $now): void
    {
        $reached = (int) cache()->get(self::REACHED, 0);
        $until = microtime(true) + self::SECONDS;
        $ids = Item::query()->where('shown', true)->whereIn('page_id', Access::tidy())->orderBy('id')->pluck('id');
        foreach ($ids->filter(fn (int $id) => $id > $reached)->merge($ids->filter(fn (int $id) => $id <= $reached))->chunk(50) as $chunk) {
            $items = $this->shown()->whereKey($chunk->all())->get()->sortBy(fn (Item $item) => $chunk->search($item->id));
            $results = [];
            foreach ($items as $item) {
                if (microtime(true) > $until) {
                    break;
                }
                $results[$item->id] = $read($item);
                $reached = $item->id;
            }
            $this->save($items->whereIn('id', array_keys($results)), $results, $now);
            if (microtime(true) > $until) {
                break;
            }
        }
        cache()->forever(self::REACHED, $reached);
    }

    private function shown(): Builder
    {
        return Item::query()->where('shown', true)->with(['node', 'server.node', 'server.allocation', 'server.egg'])->orderBy('id');
    }

    /** @param  array<int, array{state: string, reading: array<string, mixed>}>  $results */
    private function save(Collection $items, array $results, int $now): void
    {
        // Maintenance, planned on a page or a server's own, counts no down time, closes the problems of its rows and sends no alerts for them.
        $this->maintenance ??= [...(config('dutc-status.posts') ? Post::maintenance($now) : []), ...Maintenance::items($now)];
        foreach ($results as $id => $result) {
            $results[$id]['state'] = Judge::shown($result['state'], in_array($id, $this->maintenance, true));
        }
        $states = collect($results);
        History::add($states->whereIn('state', ['up', 'down'])->map(fn (array $result) => ['up' => $result['state'] === 'up', 'ms' => $result['reading']['ms'] ?? null])->all(), $now);
        History::close($states->where('state', 'off')->keys()->all(), $now);
        History::close($states->where('state', 'maintenance')->keys()->all(), $now, quietly: true);
        foreach ($items as $item) {
            $item->fill($results[$item->id])->saveQuietly();
        }
    }

    /** The main page's rows: the panel, every node and every server, with a plain label. Servers are shown once an admin picks them. */
    public static function addMissing(): void
    {
        $page = Page::main()->id;
        $mine = fn () => Item::query()->where('page_id', $page);
        $have = $mine()->get(['kind', 'node_id', 'server_id']);
        $panel = [['panel', 'Panel website', null], ['database', 'Database', null], ['jobs', 'Background jobs', 'Emails, backups and installs.']];
        foreach ($panel as $i => [$kind, $label, $note]) {
            if (!$have->contains('kind', $kind)) {
                Item::query()->create(['page_id' => $page, 'kind' => $kind, 'label' => $label, 'note' => $note, 'section' => 'Game panel', 'shown' => true, 'sort' => $i]);
            }
        }

        foreach (Node::query()->whereNotIn('id', $have->where('kind', 'node')->pluck('node_id'))->orderBy('id')->get() as $node) {
            $number = $mine()->where('kind', 'node')->count() + 1;
            $row = ['page_id' => $page, 'node_id' => $node->id, 'section' => 'Locations', 'shown' => true];
            Item::query()->create($row + ['kind' => 'node', 'label' => "Location $number", 'note' => 'Starting and stopping servers.', 'sort' => 1000 + 10 * $number]);
            Item::query()->create($row + ['kind' => 'files', 'label' => "Location $number, file transfer", 'sort' => 1001 + 10 * $number]);
        }

        foreach (Server::query()->with('egg')->whereNotIn('id', $have->where('kind', 'server')->pluck('server_id'))->orderBy('id')->get() as $server) {
            // Named after its game, never after the server: that name is often someone's own.
            $number = $mine()->where('kind', 'server')->whereHas('server', fn ($query) => $query->where('egg_id', $server->egg_id))->count() + 1;
            Item::query()->create([
                'page_id' => $page, 'kind' => 'server', 'server_id' => $server->id, 'label' => mb_substr($server->egg->name, 0, 90) . " $number",
                'section' => 'Game servers', 'answers' => self::isMinecraft($server), 'sort' => 100 + $server->id,
            ]);
        }
    }

    public static function isMinecraft(Server $server): bool
    {
        return in_array('minecraft', array_map('strtolower', $server->egg->tags ?? []), true) || str_contains(strtolower($server->egg->name), 'minecraft');
    }

    /** @return array{state: string, reading: array<string, mixed>} */
    private function read(Item $item, string $jobs): array
    {
        $target = $item->target ?? [];

        return match ($item->kind) {
            'panel' => $this->timed(fn () => Probes::http(rtrim((string) config('app.url'), '/') . '/up')),
            'database' => $this->timed(fn () => DB::select('select 1')),
            'jobs' => ['state' => $jobs, 'reading' => []],
            'node' => $this->node($item->node),
            'files' => !$item->node || $item->node->isUnderMaintenance() ? ['state' => 'off', 'reading' => []]
                : $this->timed(fn () => Probes::tcp((string) ($item->node->daemon_sftp_alias ?: $item->node->fqdn), (int) $item->node->daemon_sftp, 'SSH-')),
            'server' => $this->server($item),
            'http' => $this->timed(fn () => Probes::http((string) ($target['url'] ?? ''), (int) ($target['expect'] ?? 200))),
            'tcp' => $this->timed(fn () => Probes::tcp((string) ($target['host'] ?? ''), (int) ($target['port'] ?? 0), (string) ($target['starts'] ?? ''))),
            default => ['state' => 'unknown', 'reading' => []],
        };
    }

    /**
     * One check, tried twice before it counts as down.
     *
     * @return array{state: string, reading: array<string, mixed>}
     */
    private function timed(callable $check): array
    {
        for ($try = 1; ; $try++) {
            $started = hrtime(true);
            try {
                $extra = $check();
                $ms = (int) round((hrtime(true) - $started) / 1e6);

                return ['state' => 'up', 'reading' => ['ms' => $ms] + (is_array($extra) && !array_is_list($extra) ? $extra : [])];
            } catch (Throwable) {
                if ($try === 2) {
                    return ['state' => 'down', 'reading' => []];
                }
                sleep(2);
            }
        }
    }

    /** @return array{state: string, reading: array<string, mixed>} */
    private function node(?Node $node): array
    {
        if (!$node || $node->isUnderMaintenance()) {
            return ['state' => 'off', 'reading' => []];
        }
        $reading = $this->ask($node);

        return ['state' => $reading['servers'] === null ? 'down' : 'up', 'reading' => $reading['ms'] === null ? [] : ['ms' => $reading['ms']]];
    }

    /** Two small requests per node each minute, shared by the node and all its servers. */
    private function ask(Node $node): array
    {
        if (isset($this->nodes[$node->id])) {
            return $this->nodes[$node->id];
        }

        $reading = ['servers' => null, 'machine' => null, 'ms' => null];
        $result = $this->timed(function () use ($node, &$reading): void {
            $list = (array) Http::daemon($node)->connectTimeout(3)->timeout(8)->get('/api/servers')->throw()->json();
            $reading['servers'] = [];
            foreach ($list as $entry) {
                $reading['servers'][$entry['configuration']['uuid'] ?? ''] = array_intersect_key($entry, array_flip(['state', 'is_suspended', 'utilization']));
            }
        });
        $reading['ms'] = $result['reading']['ms'] ?? null;

        if ($reading['servers'] !== null) {
            try {
                $reading['machine'] = Http::daemon($node)->connectTimeout(3)->timeout(5)->get('/api/system/utilization')->throw()->json();
            } catch (Throwable) {
                // Only the load figures are missing then.
            }
        }

        return $this->nodes[$node->id] = $reading;
    }

    /** @return array{state: string, reading: array<string, mixed>} */
    private function server(Item $item): array
    {
        $server = $item->server;
        if (!$server || $server->node->isUnderMaintenance() || !$server->isInstalled()) {
            return ['state' => 'off', 'reading' => []];
        }

        return $this->servers["$server->id:$item->answers:$item->always_on"] ??= $this->askServer($item, $server);
    }

    /** @return array{state: string, reading: array<string, mixed>} */
    private function askServer(Item $item, Server $server): array
    {
        $wings = $this->ask($server->node)['servers'][$server->uuid] ?? null;
        $running = ($wings['state'] ?? '') === 'running';
        $reading = [];
        $answered = null;
        // Not asked when the node is silent: the row is unknown then anyway, and 25 games on a dead node would take minutes.
        if ($item->answers && $server->allocation && $running) {
            $ip = $server->allocation->ip;
            $host = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? $ip : $server->node->fqdn;
            $ping = $this->timed(fn () => Probes::minecraft($host, $server->allocation->port));
            $answered = $ping['state'] === 'up';
            $reading = $ping['reading'];
        }
        if ($running && !$item->answers && config('dutc-status.player_counter')) {
            $reading += self::counted($server) ?? [];
        }
        if ($running) {
            $usage = $wings['utilization'] ?? [];
            $reading += ['cpu' => round((float) ($usage['cpu_absolute'] ?? 0), 1), 'mem' => (int) ($usage['memory_bytes'] ?? 0), 'running_ms' => (int) ($usage['uptime'] ?? 0)];
            $reading += $server->memory ? ['mem_limit' => $server->memory * 1048576] : [];
        }

        return ['state' => Judge::server($wings, $answered, $item->always_on), 'reading' => $reading];
    }

    /**
     * Players through the Player Counter add-on, when it is on and has a query for the game. Only the two counts are
     * kept, never names. A game that does not answer is asked again after 10 minutes, so it cannot slow every round.
     *
     * @return ?array{players: int, max: int}
     */
    public static function counted(Server $server): ?array
    {
        $wait = "dutc-status.players-wait.$server->id";
        if (cache()->has($wait)) {
            return null;
        }
        try {
            // The relation exists only while Player Counter is on; otherwise this throws and nothing is asked.
            $query = $server->egg->gameQuery()->first();
            $answer = $query?->runQuery($server);
        } catch (Throwable) {
            $query = $answer = null;
        }
        if (!is_numeric($answer['current_players'] ?? null) || !is_numeric($answer['max_players'] ?? null)) {
            if ($query) {
                cache()->put($wait, true, 600);
            }

            return null;
        }

        return ['players' => max(0, (int) $answer['current_players']), 'max' => max(0, (int) $answer['max_players'])];
    }

    /** @return list<array<string, mixed>> load, memory and disk of every shown node, by its label */
    private function machines(Collection $items): array
    {
        return $items->where('kind', 'node')->sortBy('sort')->map(function (Item $item): array {
            $machine = $this->nodes[$item->node_id]['machine'] ?? null;

            return ['label' => $item->label] + (empty($machine['memory_total']) ? [] : ['host' => [
                'cpu' => round((float) ($machine['cpu_percent'] ?? 0), 1),
                'mem' => (int) $machine['memory_used'], 'mem_total' => (int) $machine['memory_total'],
                'disk' => (int) ($machine['disk_used'] ?? 0), 'disk_total' => (int) ($machine['disk_total'] ?? 0),
            ]]);
        })->values()->all();
    }

    /** Certificates change every few months, so they are looked at twice a day. */
    private function certificates(Collection $items, int $now): void
    {
        $addresses = [];
        foreach ($items as $item) {
            $url = match ($item->kind) {
                'panel' => (string) config('app.url'),
                'node' => $item->node?->getConnectionAddress(),
                'http' => (string) ($item->target['url'] ?? ''),
                default => null,
            };
            $parts = $url ? parse_url($url) : [];
            if (($parts['scheme'] ?? '') === 'https' && isset($parts['host'])) {
                $addresses[] = [$item->label, $parts['host'], (int) ($parts['port'] ?? 443)];
            }
        }

        $saved = cache()->get(self::CERTIFICATES);
        if ($saved && $now - $saved['at'] < 43200 && $saved['for'] === $addresses) {
            return;
        }
        cache()->forever(self::CERTIFICATES, ['at' => $now, 'for' => $addresses, 'list' => array_map(
            fn (array $address) => ['label' => $address[0], 'days' => Probes::certificateDays($address[1], $address[2])], $addresses,
        )]);
    }

    /** @return list<array{label: string, days: ?int}> */
    public static function savedCertificates(): array
    {
        return cache()->get(self::CERTIFICATES)['list'] ?? [];
    }
}
