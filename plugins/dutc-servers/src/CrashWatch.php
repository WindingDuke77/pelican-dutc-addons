<?php

namespace WindingDuke77\DutcServers;

use App\Models\Node;
use App\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;
use WindingDuke77\DutcServers\Notifications\ServerStopped;

/**
 * Crash alerts. Pelican fires no event when a server stops, so each minute every node is asked for its servers' states
 * and a server seen going from running to stopped, with nobody having stopped it, is reported to its owner.
 */
class CrashWatch
{
    private const CACHE = 'dutc-servers.crash-watch';

    /** Wings sends its activity log (console power buttons, typed commands) in batches up to a minute late. */
    public const SETTLE = 90;

    /** Power actions or console commands this long before a stop was seen mean somebody stopped it. */
    public const QUIET = 180;

    /** At most one alert per server in this many seconds. */
    public const GAP = 1800;

    public function run(): void
    {
        $now = time();
        $last = (array) cache()->get(self::CACHE, []);
        $seen = [];

        foreach (Server::query()->with(['node', 'transfer'])->get()->groupBy('node_id') as $servers) {
            $states = $this->ask($servers->first()->node);
            foreach ($servers as $server) {
                $state = $states === null ? null : ($states[$server->uuid] ?? null);
                [$seen[$server->id], $stoppedAt] = self::judge($last[$server->id] ?? null, $state, $server->isInConflictState(), $now);
                if ($stoppedAt !== null) {
                    $this->alert($server, $stoppedAt);
                }
            }
        }

        // Kept briefly, so a watch that has not run for a while starts afresh instead of comparing with old states.
        cache()->put(self::CACHE, $seen, 600);
    }

    /**
     * One server, one round. $state is what Wings says now, null when its node did not answer or does not list it.
     * $busy is suspended, installing, restoring, moving or on a node under maintenance.
     *
     * @param  ?array{state: ?string, stopped: ?int}  $last  what the previous round kept
     * @return array{0: array{state: ?string, stopped: ?int}, 1: ?int} what to keep, and the time of a stop that is
     *                                                                   now ready to check against the activity log
     */
    public static function judge(?array $last, ?string $state, bool $busy, int $now): array
    {
        $stopped = $last['stopped'] ?? null;
        if ($busy) {
            $stopped = null;
        } elseif ($state !== null && ($last['state'] ?? null) === 'running' && in_array($state, ['offline', 'exited'], true)) {
            $stopped = $now;
        }

        $ready = $stopped !== null && $now - $stopped >= self::SETTLE;

        return [['state' => $state, 'stopped' => $ready ? null : $stopped], $ready ? $stopped : null];
    }

    private function alert(Server $server, int $stoppedAt): void
    {
        $stoppedByHand = $server->activity()
            ->where(fn ($query) => $query->where('event', 'like', 'server:power.%')->orWhere('event', 'server:console.command'))
            ->where('timestamp', '>=', now()->setTimestamp($stoppedAt - self::QUIET))
            ->exists();

        if ($stoppedByHand
            || !$server->user
            || DB::table('dutc_servers_crash_optout')->where('server_id', $server->id)->exists()
            // add() only stores when the key is missing, so two alerts within the gap cannot both get through.
            || !cache()->add("dutc-servers.crash-alerted.$server->id", true, self::GAP)) {
            return;
        }

        try {
            $server->user->notify(new ServerStopped($server));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** @return ?array<string, string> each server's state by uuid, or null when the node did not answer */
    private function ask(Node $node): ?array
    {
        if ($node->isUnderMaintenance()) {
            return null;
        }

        try {
            $list = (array) Http::daemon($node)->connectTimeout(3)->timeout(8)->get('/api/servers')->throw()->json();
        } catch (Throwable) {
            return null;
        }

        $states = [];
        foreach ($list as $entry) {
            $states[$entry['configuration']['uuid'] ?? ''] = (string) ($entry['state'] ?? '');
        }

        return $states;
    }
}
