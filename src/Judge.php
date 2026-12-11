<?php

namespace WindingDuke77\DutcStatus;

/** What a reading means for visitors. */
final class Judge
{
    /** A game that has just started needs a few minutes before it answers (milliseconds). */
    private const WARM_UP = 600_000;

    /**
     * @param  ?array<string, mixed>  $wings  the node's entry for the server, or null when the node did not answer
     * @param  ?bool  $answered  whether the game answered, or null when it was not asked
     */
    public static function server(?array $wings, ?bool $answered, bool $alwaysOn): string
    {
        if ($wings === null) {
            // The node being down is its own problem on the page; this server may still be running.
            return $answered ? 'up' : 'unknown';
        }
        if ($wings['is_suspended'] ?? false) {
            return 'off';
        }

        return match ((string) ($wings['state'] ?? '')) {
            'running' => $answered !== false ? 'up' : (($wings['utilization']['uptime'] ?? 0) < self::WARM_UP ? 'starting' : 'down'),
            'starting' => 'starting',
            default => $alwaysOn ? 'down' : 'off',
        };
    }

    /**
     * A row in maintenance, planned on its page or its server's own, shows as Maintenance whatever was read,
     * so a stopped or broken server counts no down time and sends no alert.
     */
    public static function shown(string $read, bool $maintenance): string
    {
        return $maintenance ? 'maintenance' : $read;
    }

    /**
     * Background jobs. Pelican's single worker can be held for an hour by another add-on's job (a file sync, a backup
     * read), so an old heartbeat behind a job that started under 2 hours ago is busy, not down.
     *
     * @param  ?int  $beat  when the latest heartbeat ran
     * @param  ?int  $busy  when the job the worker is on now started, or null when it is idle
     * @param  int  $first  when the add-on first ran, so a new install waits for its first heartbeat
     */
    public static function jobs(int $now, ?int $beat, ?int $busy, int $first): string
    {
        return match (true) {
            $beat !== null && $now - $beat < 600, $busy !== null && $now - $busy < 7200 => 'up',
            $now - $first < 600 => 'unknown',
            default => 'down',
        };
    }
}
