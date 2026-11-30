<?php

namespace WindingDuke77\DutcGames\Jobs;

use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;
use WindingDuke77\DutcGames\Games;
use WindingDuke77\DutcGames\Models\Run;
use WindingDuke77\DutcGames\Services\LuaScanner;

/** Reads every Lua file (and the Lua inside .gma packs) through Wings and records what looks like a backdoor. Changes nothing. */
class ScanServer implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    private const MAX_FINDINGS = 1000;

    public function __construct(public int $serverId) {}

    public function handle(): void
    {
        $server = Server::query()->findOrFail($this->serverId);
        $config = (array) config('dutc-games.backdoor_scanner');
        $daemon = Games::daemon($server, 120);
        $scanner = new LuaScanner((array) ($config['net_names'] ?? []), (array) ($config['strings'] ?? []));
        $limits = ['lua' => (int) ($config['max_lua_kb'] ?? 1024) * 1024, 'gma' => (int) ($config['gma_max_mb'] ?? 64) * 1048576];
        $maxFiles = (int) ($config['max_files'] ?? 20000);

        $queue = array_values(array_filter((array) ($config['folders'] ?? []), fn ($path) => is_string($path) && Games::safePath(trim($path, '/'))));
        $stats = ['files' => 0, 'folders' => 0, 'too_big' => 0, 'unreadable' => 0, 'stopped_early' => false];
        $findings = [];

        while (($path = array_shift($queue)) !== null) {
            if (++$stats['folders'] > $maxFiles) {
                $stats['stopped_early'] = true;
                break;
            }

            foreach (Games::list($daemon, trim($path, '/')) as $entry) {
                $name = (string) ($entry['name'] ?? '');
                if (!Games::safeName($name) || ($entry['symlink'] ?? false)) {
                    continue;
                }

                $full = trim($path, '/') . '/' . $name;
                if (!($entry['file'] ?? false)) {
                    $queue[] = $full;

                    continue;
                }

                $type = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!isset($limits[$type])) {
                    continue;
                }
                if ($stats['files'] >= $maxFiles) {
                    $stats['stopped_early'] = true;
                    break 2;
                }
                if ((int) ($entry['size'] ?? 0) > $limits[$type]) {
                    $stats['too_big']++;

                    continue;
                }

                try {
                    $content = (string) $daemon->getContent('/' . $full);
                } catch (Throwable) {
                    $stats['unreadable']++;

                    continue;
                }
                $stats['files']++;

                $sources = $type === 'lua' ? [$full => $content] : [];
                foreach ($type === 'gma' ? LuaScanner::gmaLuaFiles($content) : [] as $inner => $code) {
                    $sources["$full: $inner"] = $code;
                }
                unset($content);

                foreach ($sources as $file => $code) {
                    foreach ($scanner->scan($code) as $finding) {
                        $findings[] = ['file' => mb_scrub((string) $file, 'UTF-8')] + $finding;
                    }
                }
            }
        }

        $order = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($findings, fn ($a, $b) => [$order[$a['severity']], $a['file'], $a['line']] <=> [$order[$b['severity']], $b['file'], $b['line']]);

        Run::finish($this->serverId, 'scan', $stats + [
            'total' => count($findings),
            'findings' => array_slice($findings, 0, self::MAX_FINDINGS),
        ]);
    }

    public function failed(Throwable $exception): void
    {
        try {
            Run::finish($this->serverId, 'scan', null, 'The scan stopped: ' . $exception->getMessage());
        } catch (Throwable) {
            // The server was deleted while it was being scanned.
        }
    }
}
