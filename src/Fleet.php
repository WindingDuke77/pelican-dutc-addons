<?php

namespace WindingDuke77\DutcMetrics;

use App\Models\Egg;
use App\Models\Node;
use App\Models\Server;
use Illuminate\Support\Facades\DB;
use WindingDuke77\DutcAdmin\Models\Location;
use WindingDuke77\DutcAdmin\Providers\DutcAdminPluginProvider;

/** Reads the samples for the pages. Admins only see servers on the nodes their role may use. */
final class Fleet
{
    /** A group with nothing in it yet. Limits are INF when unlimited. */
    public const BLANK = ['servers' => 0, 'cpu' => 0.0, 'memory' => 0, 'disk' => 0, 'cpu_peak' => 0.0, 'memory_peak' => 0, 'rx' => 0, 'tx' => 0, 'cpu_limit' => 0.0, 'memory_limit' => 0.0, 'disk_limit' => 0.0];

    /** @var array<string, mixed> per request, so the widgets on one page share their queries */
    private static array $memo = [];

    /**
     * Totals per bucket for one server, or for every server the admin may see; null where nothing was sampled.
     *
     * @return array<int, ?object{cpu: float, cpu_max: float, memory: int, memory_max: int, disk: int, rx: int, tx: int}> bucket start => totals, oldest first
     */
    public static function series(int $range, ?int $serverId = null): array
    {
        $step = self::step($range);
        $from = Rollup::bucket(time() - $range, $step) + $step;

        $rows = DB::table(Sampler::TABLE)
            ->where('step', $step)
            ->where('bucket', '>=', $from)
            ->when($serverId,
                fn ($query) => $query->where('server_id', $serverId),
                fn ($query) => $query->whereIn('server_id', Server::query()->whereIn('node_id', self::nodeIds())->select('id')))
            ->groupBy('bucket')
            // One row per server and bucket, so for one server sum(disk) is its own disk use.
            ->selectRaw('bucket, sum(cpu) as cpu, sum(cpu_max) as cpu_max, sum(memory) as memory, sum(memory_max) as memory_max, sum(disk) as disk, sum(rx) as rx, sum(tx) as tx')
            ->get()
            ->keyBy('bucket');

        $points = [];
        for ($at = $from; $at <= time(); $at += $step) {
            $points[$at] = $rows->get($at);
        }

        return $points;
    }

    /**
     * One row per group ('fleet', 'node', 'location', 'egg' or 'tag'): servers, use now, peaks and traffic over the
     * range, and for the fleet, nodes and locations the limits with over-allocation.
     *
     * @return array<string, array<string, mixed>> group key => BLANK's fields plus 'name'
     */
    public static function breakdown(string $by, int $range): array
    {
        $groupsOf = self::grouper($by);
        $rows = [];
        $add = function (array $source, array $values) use (&$rows, $groupsOf): void {
            foreach ($groupsOf($source) as $key => $label) {
                $rows[$key] ??= ['name' => $label] + self::BLANK;
                foreach ($values as $field => $value) {
                    $rows[$key][$field] += $value;
                }
            }
        };

        foreach (Server::query()->whereIn('node_id', self::nodeIds())->get(['node_id', 'egg_id']) as $server) {
            $add($server->getAttributes(), ['servers' => 1]);
        }

        foreach (self::latest() as $row) {
            $add($row, ['cpu' => (float) $row['cpu'], 'memory' => (int) $row['memory'], 'disk' => (int) $row['disk']]);
        }

        $buckets = self::buckets($range);
        foreach ($buckets as $row) {
            $add($row, ['rx' => (int) $row['rx'], 'tx' => (int) $row['tx']]);
        }
        foreach (Rollup::peaks($buckets, $groupsOf) as $key => $peak) {
            $rows[$key]['cpu_peak'] = $peak['cpu'];
            $rows[$key]['memory_peak'] = $peak['memory'];
        }

        if (in_array($by, ['fleet', 'node', 'location'], true)) {
            $unit = config('panel.use_binary_prefix') ? 1048576 : 1000000; // node limits are in MiB (or MB)
            foreach (Node::query()->whereIn('id', self::nodeIds())->get() as $node) {
                $add(['node_id' => $node->id, 'egg_id' => 0], [
                    'cpu_limit' => Rollup::limit((int) $node->cpu, (int) $node->cpu_overallocate),
                    'memory_limit' => Rollup::limit((int) $node->memory, (int) $node->memory_overallocate) * $unit,
                    'disk_limit' => Rollup::limit((int) $node->disk, (int) $node->disk_overallocate) * $unit,
                ]);
            }
        }

        uasort($rows, fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']));

        return $rows;
    }

    public static function percent(float $value): string
    {
        return format_number($value, maxPrecision: 1) . ' %';
    }

    public static function bytes(float $value): string
    {
        return convert_bytes_to_readable((int) $value);
    }

    /**
     * The unit convert_bytes_to_readable would give the largest value, so a chart's axis reads like the figures.
     *
     * @return array{0: int, 1: string} bytes per unit, unit name
     */
    public static function unit(float $largest, bool $binary): array
    {
        $base = $binary ? 1024 : 1000;
        $names = $binary ? ['Bytes', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'] : ['Bytes', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $power = 0;
        while ($power < count($names) - 1 && $largest >= $base ** ($power + 1)) {
            $power++;
        }

        return [$base ** $power, $names[$power]];
    }

    /** "X free of Y" (or "X over Y") for a limit, as a percentage of a core or in bytes. */
    public static function headroom(float $limit, float $used, bool $bytes): string
    {
        if (is_infinite($limit)) {
            return 'No limit';
        }
        $format = fn (float $value) => $bytes ? self::bytes($value) : self::percent($value);
        $left = $limit - $used;

        return $format(abs($left)) . ($left < 0 ? ' over ' : ' free of ') . $format($limit);
    }

    private static function step(int $range): int
    {
        return Rollup::stepFor($range, config('dutc-metrics.keep_hours'));
    }

    /** @return int[] */
    private static function nodeIds(): array
    {
        return self::$memo['nodes'] ??= user()?->accessibleNodes()->pluck('id')->all() ?? [];
    }

    /** @return array<int, array<string, mixed>> each server's latest reading, with its node and egg */
    private static function latest(): array
    {
        $step = min(array_keys(config('dutc-metrics.keep_hours')));

        return self::$memo['latest'] ??= self::joined()
            ->where(Sampler::TABLE . '.step', $step)
            ->where(Sampler::TABLE . '.bucket', '>=', Rollup::bucket(time(), $step) - 2 * $step)
            ->orderBy(Sampler::TABLE . '.bucket')
            ->get([Sampler::TABLE . '.server_id', 'servers.node_id', 'servers.egg_id', Sampler::TABLE . '.cpu', Sampler::TABLE . '.memory', Sampler::TABLE . '.disk'])
            ->keyBy('server_id') // the latest bucket wins
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * Peaks and traffic per bucket for each node and egg pair, so any grouping can be added up from them without
     * counting a server twice, and without reading every server's every bucket.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function buckets(int $range): array
    {
        $step = self::step($range);

        return self::$memo["buckets.$range"] ??= self::joined()
            ->where(Sampler::TABLE . '.step', $step)
            ->where(Sampler::TABLE . '.bucket', '>=', time() - $range)
            ->groupBy(Sampler::TABLE . '.bucket', 'servers.node_id', 'servers.egg_id')
            ->select(Sampler::TABLE . '.bucket', 'servers.node_id', 'servers.egg_id')
            // Unqualified: these names are only in the samples table, and a raw expression gets no table prefix.
            ->selectRaw('sum(cpu_max) as cpu, sum(memory_max) as memory, sum(rx) as rx, sum(tx) as tx')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    private static function joined(): \Illuminate\Database\Query\Builder
    {
        return DB::table(Sampler::TABLE)
            ->join('servers', 'servers.id', '=', Sampler::TABLE . '.server_id')
            ->whereIn('servers.node_id', self::nodeIds());
    }

    /** @return callable(array): array<string, string> a row with node_id and egg_id => its groups, as key => label */
    private static function grouper(string $by): callable
    {
        $nodes = Node::query()->get(['id', 'name', 'tags'])->keyBy('id');
        $eggs = Egg::query()->get(['id', 'name', 'tags'])->keyBy('id');

        return match ($by) {
            'node' => fn (array $row) => ['node-' . $row['node_id'] => $nodes->get($row['node_id'])->name ?? 'Unknown node'],
            'egg' => fn (array $row) => ['egg-' . $row['egg_id'] => $eggs->get($row['egg_id'])->name ?? 'Unknown egg'],
            // A server has the tags of its node and of its egg, each counted once.
            'tag' => fn (array $row) => collect([...(array) $nodes->get($row['node_id'])?->tags, ...(array) $eggs->get($row['egg_id'])?->tags])
                ->filter(fn ($tag) => is_string($tag) && $tag !== '')
                ->mapWithKeys(fn (string $tag) => ["tag-$tag" => $tag])
                ->all(),
            'location' => self::locations(),
            default => fn () => ['fleet' => 'Fleet'],
        };
    }

    /**
     * Whether DUTC Admin (which has the locations) is installed and enabled. Pelican autoloads every add-on on disk,
     * even disabled or uninstalled ones, so the class existing says nothing; its provider is only loaded when enabled.
     * Either add-on's settings can also turn locations off.
     */
    public static function hasLocations(): bool
    {
        return config('dutc-metrics.locations') && app()->providerIsLoaded(DutcAdminPluginProvider::class) && config('dutc-admin.locations');
    }

    /** Locations come from DUTC Admin, when it is installed; a node is in at most one. */
    private static function locations(): callable
    {
        $of = [];
        foreach (self::hasLocations() ? Location::query()->with('nodes')->get() : [] as $location) {
            foreach ($location->nodes as $node) {
                $of[$node->id] = ['location-' . $location->getKey() => (string) $location->short];
            }
        }

        return fn (array $row) => $of[(int) $row['node_id']] ?? ['location-none' => 'No location'];
    }
}
