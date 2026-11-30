<?php

namespace WindingDuke77\DutcMetrics;

use App\Models\Node;
use App\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Runs every minute: one Wings request per node for every server's usage, added to each step's current bucket. */
final class Sampler
{
    public const TABLE = 'dutc_metrics_samples';

    // Last traffic counters per server id, to turn Wings' running totals into bytes per minute.
    private const COUNTERS = 'dutc-metrics.counters';

    /** @return int how many servers were sampled */
    public function run(?int $now = null): int
    {
        $now ??= time();
        $servers = Server::query()->get(['id', 'uuid', 'node_id'])->keyBy('uuid');
        $readings = [];

        // shortcut: nodes are asked one after another (2 s to connect, 5 s in all); use Http::pool for fleets of many nodes.
        foreach (Node::query()->whereIn('id', $servers->pluck('node_id')->unique())->get() as $node) {
            try {
                foreach ((array) Http::daemon($node)->connectTimeout(2)->timeout(5)->get('/api/servers')->throw()->json() as $item) {
                    $server = $servers->get($item['configuration']['uuid'] ?? '');
                    if (!$server || (int) $server->node_id !== $node->id) {
                        continue;
                    }
                    $usage = $item['utilization'] ?? [];
                    $readings[$server->id] = [
                        'cpu' => (float) ($usage['cpu_absolute'] ?? 0),
                        'memory' => (int) ($usage['memory_bytes'] ?? 0),
                        'disk' => (int) ($usage['disk_bytes'] ?? 0),
                        'rx' => (int) ($usage['network']['rx_bytes'] ?? 0),
                        'tx' => (int) ($usage['network']['tx_bytes'] ?? 0),
                    ];
                }
            } catch (Throwable) {
                // A node that is down or answers oddly only leaves a gap in its own servers' charts.
                continue;
            }
        }

        $this->store($readings, $now);
        $this->prune($now);

        return count($readings);
    }

    /** @param  array<int, array{cpu: float, memory: int, disk: int, rx: int, tx: int}>  $readings */
    private function store(array $readings, int $now): void
    {
        $buckets = [];
        foreach (array_keys(config('dutc-metrics.keep_hours')) as $step) {
            $buckets[$step] = Rollup::bucket($now, $step);
        }
        if (!$readings || !$buckets) {
            return;
        }

        $existing = DB::table(self::TABLE)
            ->where(function ($query) use ($buckets) {
                foreach ($buckets as $step => $bucket) {
                    $query->orWhere(fn ($query) => $query->where('step', $step)->where('bucket', $bucket));
                }
            })
            ->get()
            ->keyBy(fn ($row) => "$row->server_id:$row->step");

        $counters = cache()->get(self::COUNTERS, []);
        $rows = [];
        foreach ($readings as $id => $reading) {
            $traffic = ['rx' => Rollup::delta($counters[$id][0] ?? null, $reading['rx']), 'tx' => Rollup::delta($counters[$id][1] ?? null, $reading['tx'])];
            $counters[$id] = [$reading['rx'], $reading['tx']];
            foreach ($buckets as $step => $bucket) {
                $row = $existing->get("$id:$step");
                $rows[] = ['server_id' => $id, 'step' => $step, 'bucket' => $bucket] + Rollup::merge($row ? (array) $row : null, $traffic + $reading);
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table(self::TABLE)->upsert($chunk, ['server_id', 'step', 'bucket'], ['samples', 'cpu', 'cpu_max', 'memory', 'memory_max', 'disk', 'rx', 'tx']);
        }

        // Only servers read this time, so deleted servers drop out.
        cache()->forever(self::COUNTERS, array_intersect_key($counters, $readings));
    }

    private function prune(int $now): void
    {
        foreach (config('dutc-metrics.keep_hours') as $step => $hours) {
            DB::table(self::TABLE)->where('step', $step)->where('bucket', '<', $now - $hours * 3600)->delete();
        }
    }
}
