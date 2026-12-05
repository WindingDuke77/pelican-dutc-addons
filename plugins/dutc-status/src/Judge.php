<?php

namespace WindingDuke77\DutcStatus;

/** What a server's reading means for visitors. */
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
}
