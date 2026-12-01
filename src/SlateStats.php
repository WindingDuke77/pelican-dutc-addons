<?php

namespace WindingDuke77\DutcTheme;

use App\Enums\ContainerStatus;
use App\Enums\ServerResourceType as R;
use App\Models\Server;
use Throwable;

/** Figures shown on the server cards and in the server sidebar, formatted the way the old panel did. */
final class SlateStats
{
    /** @return array<string, string|bool> */
    public static function for(Server $server): array
    {
        $condition = $server->condition;
        $running = $condition === ContainerStatus::Running;
        $color = method_exists($condition, 'getColor') ? $condition->getColor() : 'gray';
        $players = $running ? self::players($server) : null;

        return [
            'statusLabel' => method_exists($condition, 'getLabel') ? $condition->getLabel() : '',
            'tone' => match ($color) {
                'success' => 'online',
                'danger' => 'offline',
                default => 'pending',
            },
            'cpu' => $running ? $server->formatResource(R::CPU) : '--',
            'cpuShort' => $running ? round(R::CPU->getResourceAmount($server)) . '%' : '--',
            'memory' => self::pair($running ? $server->formatResource(R::Memory, 1) : '--', $server->formatResource(R::MemoryLimit, 1)),
            'memoryShort' => $running ? $server->formatResource(R::Memory, 1) : '--',
            'disk' => self::pair($server->formatResource(R::Disk, 1), $server->formatResource(R::DiskLimit, 1)),
            'diskShort' => $server->formatResource(R::Disk, 1),
            // null hides the players line on games without a query (no Player Counter, or not set up for this egg).
            'players' => $players ? $players['current_players'] . ' / ' . $players['max_players'] : null,
            'playersShort' => $players ? (string) $players['current_players'] : '--',
            'address' => self::address($server),
        ];
    }

    /** The server's primary subdomain when DUTC Network has one for it (as hosting panels often show a domain), else its IP and port. */
    public static function address(Server $server): string
    {
        // Pelican autoloads every add-on on disk, even disabled or uninstalled ones; its provider is only loaded when enabled.
        $domain = config('dutc-theme.domains') && app()->providerIsLoaded(\WindingDuke77\DutcNetwork\Providers\DutcNetworkPluginProvider::class)
            ? \WindingDuke77\DutcNetwork\Subdomains\ServerAddress::address($server)
            : null;

        return $domain ?? $server->allocation?->display_address ?? trans('server/dashboard.none');
    }

    /** "7.3 GiB" and "18 GiB" become "7.3 / 18 GiB". */
    private static function pair(string $now, string $max): string
    {
        $unit = strrchr($max, ' ');

        return ($unit !== false && str_ends_with($now, $unit) ? substr($now, 0, -strlen($unit)) : $now) . ' / ' . $max;
    }

    /** @return array{current_players: int, max_players: int}|null */
    private static function players(Server $server): ?array
    {
        if (!config('dutc-theme.players') || !app()->providerIsLoaded(\Boy132\PlayerCounter\Providers\PlayerCounterPluginProvider::class)) {
            return null;
        }

        // The card, the sidebar and Server Details (DUTC Servers) share this key: one query per server every 30 seconds.
        // A failed query is cached as [] too (null would not be cached), so a game without query is not asked on every poll.
        $result = cache()->remember("dutc.query.$server->id", 30, function () use ($server): array {
            try {
                $result = $server->egg->gameQuery?->runQuery($server);
            } catch (Throwable) {
                return [];
            }

            return is_array($result) ? $result : [];
        });

        return isset($result['current_players'], $result['max_players']) ? $result : null;
    }
}
