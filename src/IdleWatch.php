<?php

namespace WindingDuke77\DutcServers;

use App\Enums\ContainerStatus;
use App\Facades\Activity;
use App\Filament\Server\Pages\Console;
use App\Models\Server;
use App\Repositories\Daemon\DaemonServerRepository;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;
use WindingDuke77\DutcServers\Query\MinecraftPing;
use WindingDuke77\DutcServers\Query\SourceQuery;

/**
 * Idle shutdown. Each minute every running server whose owner turned it on is asked how many players are on, with
 * the add-on's own query. Once it has been empty for the owner's number of minutes in a row, it is stopped.
 */
class IdleWatch
{
    public const MIN = 10;

    public const MAX = 240;

    public function run(): void
    {
        $minutes = DB::table('dutc_servers_idle')->pluck('minutes', 'server_id');
        if ($minutes->isEmpty()) {
            return;
        }

        foreach (Server::query()->whereIn('id', $minutes->keys())->with(['allocation', 'node', 'egg', 'user', 'transfer'])->get() as $server) {
            $key = "dutc-servers.idle.$server->id";
            $protocol = Games::protocol(Games::kind((string) $server->egg?->name, (array) $server->egg?->tags));

            if (!$protocol || !$server->allocation || $server->isInConflictState() || $server->retrieveStatus() !== ContainerStatus::Running) {
                cache()->forget($key);

                continue;
            }

            [$since, $stop] = self::decide(cache()->get($key), $this->players($server, $protocol), time(), (int) $minutes[$server->id] * 60);
            // Kept a little longer than the longest wait; a watch that has not run for a while starts afresh.
            $since === null ? cache()->forget($key) : cache()->put($key, $since, (self::MAX + 15) * 60);

            if ($stop) {
                $this->stop($server, (int) $minutes[$server->id]);
            }
        }
    }

    /**
     * One server, one round. $since is when it was first seen empty, $players is null when the query failed.
     * A failed query changes nothing: it is not taken as empty.
     *
     * @return array{0: ?int, 1: bool} the first-empty time to keep, and whether to stop the server now
     */
    public static function decide(?int $since, ?int $players, int $now, int $limit): array
    {
        if ($players === null) {
            return [$since, false];
        }
        if ($players > 0) {
            return [null, false];
        }

        $since ??= $now;

        return $now - $since >= $limit ? [null, true] : [$since, false];
    }

    /** Where to query: the primary allocation's ip, or the node's address when it listens on every address. */
    public static function host(string $ip, string $fqdn): string
    {
        return in_array($ip, ['0.0.0.0', '::', '[::]'], true) ? $fqdn : $ip;
    }

    private function players(Server $server, string $protocol): ?int
    {
        $host = self::host((string) $server->allocation->ip, (string) $server->node->fqdn);
        $port = (int) $server->allocation->port;

        if ($protocol === 'slp') {
            return MinecraftPing::players($host, $port);
        }

        // Rust (and some others) answer queries on a port of their own, set in the QUERY_PORT startup setting.
        $queryPort = $server->variables->firstWhere('env_variable', 'QUERY_PORT');
        $queryPort = $queryPort?->server_value ?? $queryPort?->default_value;

        return SourceQuery::players($host, ctype_digit((string) $queryPort) && $queryPort > 0 && $queryPort < 65536 ? (int) $queryPort : $port);
    }

    private function stop(Server $server, int $minutes): void
    {
        try {
            // power() logs server:power.stop on Pelican's shared activity logger, so this reason is saved with it.
            Activity::event('server:power.stop')->subject($server)->property(['reason' => 'idle shutdown', 'minutes' => $minutes]);
            app(DaemonServerRepository::class)->setServer($server)->power('stop');
        } catch (Throwable $exception) {
            // Not logged when the node refused, and nothing half-made is left for the next entry.
            Activity::reset();
            report($exception);

            return;
        }

        if (!$server->user) {
            return;
        }

        try {
            Notification::make()
                ->title("$server->name was stopped: nobody was on")
                ->body("Nobody was on for $minutes minutes, so it was stopped. Change this on its Server Details page.")
                ->info()
                ->actions([Action::make('open')->label('Open console')->url(Console::getUrl(panel: 'server', tenant: $server))])
                ->sendToDatabase($server->user);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
