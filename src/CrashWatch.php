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
                $entry = $states === null ? null : ($states[$server->uuid] ?? null);
                [$seen[$server->id], $event] = self::judge($last[$server->id] ?? null, $entry['state'] ?? null, $server->isInConflictState(), $now, $entry['uptime'] ?? null);
                if ($event !== null) {
                    $this->alert($server, $event['at'], $event['restarted']);
                }
            }
        }

        // Kept briefly, so a watch that has not run for a while starts afresh instead of comparing with old states.
        cache()->put(self::CACHE, $seen, 600);
    }

    /**
     * One server, one round. $state and $uptime (milliseconds) are what Wings says now, null when its node did not
     * answer or does not list it. $busy is suspended, installing, restoring, moving or on a node under maintenance.
     *
     * @param  ?array{state: ?string, uptime?: ?int, stopped: ?int, restarted?: bool}  $last  what the previous round kept
     * @return array{0: array{state: ?string, uptime: ?int, stopped: ?int, restarted: bool}, 1: ?array{at: int, restarted: bool}}
     *                                                                   what to keep, and a stop or restart that is now
     *                                                                   ready to check against the activity log
     */
    public static function judge(?array $last, ?string $state, bool $busy, int $now, ?int $uptime = null): array
    {
        $stopped = $last['stopped'] ?? null;
        $restarted = (bool) ($last['restarted'] ?? false);
        $wasRunning = ($last['state'] ?? null) === 'running';

        if ($busy) {
            $stopped = null;
        } elseif ($stopped === null && $state !== null && $wasRunning) {
            if (in_array($state, ['offline', 'exited'], true)) {
                [$stopped, $restarted] = [$now, false];
            } elseif (in_array($state, ['starting', 'running'], true) && $uptime !== null && isset($last['uptime']) && $uptime < $last['uptime']) {
                // Running at both checks but started again in between: Wings restarts a crashed server by itself.
                [$stopped, $restarted] = [$now, true];
            }
        }

        $ready = $stopped !== null && $now - $stopped >= self::SETTLE;

        return [
            ['state' => $state, 'uptime' => $uptime, 'stopped' => $ready ? null : $stopped, 'restarted' => !$ready && $stopped !== null && $restarted],
            $ready ? ['at' => $stopped, 'restarted' => $restarted] : null,
        ];
    }

    private function alert(Server $server, int $stoppedAt, bool $restarted = false): void
    {
        $stoppedByHand = $server->activity()
            ->where(fn ($query) => $query->where('event', 'like', 'server:power.%')->orWhere('event', 'server:console.command'))
            ->where('timestamp', '>=', now()->setTimestamp($stoppedAt - self::QUIET))
            ->exists();

        if ($stoppedByHand
            || !$server->user
            || self::inMaintenance($server)
            || DB::table('dutc_servers_crash_optout')->where('server_id', $server->id)->exists()
            // add() only stores when the key is missing, so two alerts within the gap cannot both get through.
            || !cache()->add("dutc-servers.crash-alerted.$server->id", true, self::GAP)) {
            return;
        }

        try {
            $server->user->notify(new ServerStopped($server, $restarted));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * DUTC Status has this server in maintenance, and that extra is on. Without DUTC Status nothing is skipped.
     * Its provider is checked too: Pelican autoloads add-ons that are disabled, and their tables may be gone.
     */
    private static function inMaintenance(Server $server): bool
    {
        $maintenance = 'WindingDuke77\DutcStatus\Maintenance';
        if (!config('dutc-servers.status_maintenance') || !class_exists($maintenance)
            || !app()->providerIsLoaded('WindingDuke77\DutcStatus\Providers\DutcStatusPluginProvider')) {
            return false;
        }

        try {
            return (bool) $maintenance::active($server);
        } catch (Throwable $exception) {
            // An alert too many beats none.
            report($exception);

            return false;
        }
    }

    /** @return ?array<string, array{state: string, uptime: ?int}> each server's state and uptime by uuid, or null when the node did not answer */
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
            $uptime = $entry['utilization']['uptime'] ?? null;
            $states[$entry['configuration']['uuid'] ?? ''] = ['state' => (string) ($entry['state'] ?? ''), 'uptime' => is_numeric($uptime) ? (int) $uptime : null];
        }

        return $states;
    }
}
