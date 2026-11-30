<?php

namespace WindingDuke77\DutcNetwork\Services;

use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use Illuminate\Support\Facades\DB;

/** Tests, from the panel, which of each node's own ports accept TCP. The last result is kept in the cache. */
final class FirewallCheck
{
    private const CACHE = 'dutc-network.firewall';

    private const UDP_EGGS = 'dutc_network_udp_eggs';

    /** @return array{checked_at: string, rows: array<string, array{node: string, what: string, address: string, state: string}>}|null */
    public static function latest(): ?array
    {
        return cache()->get(self::CACHE);
    }

    /** @return int[] */
    public static function udpEggs(): array
    {
        return DB::table(self::UDP_EGGS)->pluck('egg_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @param  array<int|string>  $eggIds */
    public static function saveUdpEggs(array $eggIds): void
    {
        $ids = Egg::query()->whereIn('id', $eggIds)->pluck('id');

        DB::transaction(function () use ($ids): void {
            DB::table(self::UDP_EGGS)->delete();
            DB::table(self::UDP_EGGS)->insert($ids->map(fn ($id) => ['egg_id' => $id])->all());
        });
    }

    public function run(): void
    {
        $udp = self::udpEggs();
        $rows = [];

        foreach (Node::query()->with('allocations.server', 'allocations.node')->orderBy('name')->get() as $node) {
            $rows["node{$node->id}-wings"] = ['node' => $node->name, 'what' => 'Wings API', 'address' => Ports::address($node->fqdn, $node->daemon_connect), 'state' => 'closed'];
            $rows["node{$node->id}-sftp"] = ['node' => $node->name, 'what' => 'SFTP', 'address' => Ports::address($node->daemon_sftp_alias ?: $node->fqdn, $node->daemon_sftp), 'state' => 'closed'];

            foreach ($node->allocations->whereNotNull('server_id')->sortBy('port') as $allocation) {
                /** @var Allocation $allocation */
                $rows["allocation{$allocation->id}"] = [
                    'node' => $node->name,
                    'what' => 'Port of ' . ($allocation->server->name ?? 'a server'),
                    'address' => Ports::ofAllocation($allocation),
                    'state' => in_array((int) $allocation->server?->egg_id, $udp, true) ? 'udp' : 'closed',
                ];
            }
        }

        $tcp = array_filter($rows, fn (array $row) => $row['state'] !== 'udp');
        foreach (Ports::openTcp(array_map(fn (array $row) => $row['address'], $tcp)) as $key => $open) {
            $rows[$key]['state'] = $open ? 'open' : 'closed';
        }

        cache()->forever(self::CACHE, ['checked_at' => now()->toIso8601String(), 'rows' => $rows]);
    }
}
