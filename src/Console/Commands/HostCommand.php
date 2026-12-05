<?php

namespace WindingDuke77\DutcStatus\Console\Commands;

use Illuminate\Console\Command;
use WindingDuke77\DutcStatus\Domains;

/**
 * Called each minute by the helper in resources/host, as the panel's own user. It hands over what it did last time and
 * gets the domains it should serve, as one line of JSON. An answer it cannot read makes the helper change nothing.
 */
class HostCommand extends Command
{
    protected $signature = 'dutc-status:host {--report : Read the helper\'s report from standard input}';

    protected $description = 'Used by the DUTC Status helper: the domains that need a certificate.';

    public function handle(): int
    {
        if ($this->option('report')) {
            $report = json_decode((string) stream_get_contents(fopen('php://stdin', 'r'), 262144), true);
            if (is_array($report)) {
                Domains::saveHost($report);
            }
        }
        $this->line((string) json_encode(['v' => 1, 'target' => Domains::target(), 'domains' => Domains::served()], JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
