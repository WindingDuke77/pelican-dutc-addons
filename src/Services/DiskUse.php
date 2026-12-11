<?php

namespace WindingDuke77\DutcFiles\Services;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use GuzzleHttp\Promise\Utils;
use GuzzleHttp\Utils as GuzzleUtils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * What uses the disk under a folder. Wings lists one folder at a time and gives no folder sizes, so the panel walks the
 * folders and adds up the file sizes, within limits that keep one count to about half a minute.
 */
class DiskUse
{
    public const MAX_DEPTH = 12;

    public const MAX_ITEMS = 50000;

    public const MAX_SECONDS = 30;

    public const TOP = 20;

    public const CACHE_SECONDS = 120;

    /**
     * @param  array<string, int>  $files  path => size
     * @param  array<int, string>  $folders  every folder found below $root
     * @return array<string, int> folder => the size of all the files found inside it, at any depth
     */
    public static function folderSizes(string $root, array $files, array $folders): array
    {
        $root = rtrim($root, '/');
        $sizes = array_fill_keys($folders, 0);
        foreach ($files as $path => $size) {
            for ($dir = substr($path, 0, (int) strrpos($path, '/')); strlen($dir) > strlen($root); $dir = substr($dir, 0, (int) strrpos($dir, '/'))) {
                if (isset($sizes[$dir])) {
                    $sizes[$dir] += $size;
                }
            }
        }

        return $sizes;
    }

    /**
     * @param  array<string, int>  $sizes  path => size
     * @return array<int, array{path: string, size: int}> the biggest $count, biggest first; empty ones left out
     */
    public static function top(array $sizes, int $count): array
    {
        $rows = [];
        foreach ($sizes as $path => $size) {
            if ($size > 0) {
                $rows[] = ['path' => (string) $path, 'size' => $size];
            }
        }
        usort($rows, fn (array $a, array $b): int => [$b['size'], $a['path']] <=> [$a['size'], $b['path']]);

        return array_slice($rows, 0, $count);
    }

    /**
     * Kept for two minutes per server and folder, so reloading the page does not walk the disk again.
     *
     * @return array{folders: array<int, array{path: string, size: int}>, files: array<int, array{path: string, size: int}>, total: int, count: int, unread: int, notes: array<int, string>, at: string}
     */
    public function run(Server $server, string $folder): array
    {
        return Cache::remember('dutc-files:disk-use:' . $server->id . ':' . sha1($folder), self::CACHE_SECONDS, fn () => $this->walk($server, $folder));
    }

    /** Folders asked for at once. Wings answers each listing quickly, so the wait is mostly the round trips. */
    public const AT_ONCE = 8;

    /** @return array{folders: array<int, array{path: string, size: int}>, files: array<int, array{path: string, size: int}>, total: int, count: int, unread: int, notes: array<int, string>, at: string} */
    private function walk(Server $server, string $folder): array
    {
        $started = microtime(true);
        $root = rtrim($folder, '/');
        $files = $folders = $notes = [];
        $items = $unread = 0;
        $queue = [];

        // The first folder through Pelican's own call, so a node that does not answer fails the count as before.
        $listings = [[$root, 0, (new DaemonFileRepository())->setServer($server)->getDirectory($root === '' ? '/' : $root)]];

        while ($listings || $queue) {
            foreach ($listings as [$path, $depth, $entries]) {
                $this->add($path, $depth, $entries, $files, $folders, $queue, $notes, $items);
            }
            $listings = [];

            if (!$queue) {
                break;
            }
            if ($items >= self::MAX_ITEMS) {
                $notes[] = 'Stopped after ' . number_format(self::MAX_ITEMS) . ' files and folders.';
                break;
            }
            if (microtime(true) - $started > self::MAX_SECONDS) {
                $notes[] = 'Stopped after ' . self::MAX_SECONDS . ' seconds.';
                break;
            }

            $batch = array_splice($queue, 0, self::AT_ONCE);
            foreach ($this->listMany($server, array_column($batch, 0)) as $i => $entries) {
                if ($entries === null) {
                    $unread++;
                } else {
                    $listings[] = [$batch[$i][0], $batch[$i][1], $entries];
                }
            }
        }

        return [
            'folders' => self::top(self::folderSizes($root, $files, $folders), self::TOP),
            'files' => self::top($files, self::TOP),
            'total' => array_sum($files),
            'count' => count($files),
            'unread' => $unread,
            'notes' => $notes,
            'at' => now()->toIso8601String(),
        ];
    }

    /**
     * Several folder listings at the same time, with Pelican's own Wings client and the same request it makes.
     *
     * @param  array<int, string>  $paths
     * @return array<int, ?array<int, array<string, mixed>>> the entries of each folder, or null when it could not be read
     */
    private function listMany(Server $server, array $paths): array
    {
        // One shared handler, as Laravel's Http::pool does: each request on its own handler would run one after another.
        $handler = GuzzleUtils::chooseHandler();
        $promises = [];
        foreach ($paths as $i => $path) {
            $promises[$i] = Http::daemon($server->node)->setHandler($handler)->async()
                ->get("/api/servers/{$server->uuid}/files/list-directory", ['directory' => $path]);
        }

        $lists = [];
        foreach (Utils::settle($promises)->wait() as $i => $result) {
            $response = $result['value'] ?? null;
            $lists[$i] = $result['state'] === 'fulfilled' && $response instanceof Response && $response->successful() && is_array($response->json())
                ? $response->json()
                : null;
        }

        return $lists;
    }

    /**
     * Adds one folder's entries: files with their sizes, and folders to read next.
     *
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function add(string $path, int $depth, array $entries, array &$files, array &$folders, array &$queue, array &$notes, int &$items): void
    {
        foreach ($entries as $entry) {
            $name = (string) ($entry['name'] ?? '');
            if ($name === '' || !empty($entry['symlink'])) {
                continue; // a link's target is counted where it really is, if it is inside this folder
            }
            $items++;
            $full = $path . '/' . $name;

            if (!empty($entry['directory'])) {
                $folders[] = $full;
                if ($depth + 1 < self::MAX_DEPTH) {
                    $queue[] = [$full, $depth + 1];
                } elseif (!in_array($deep = 'Folders more than ' . self::MAX_DEPTH . ' levels down were not counted.', $notes, true)) {
                    $notes[] = $deep;
                }

                continue;
            }

            $files[$full] = (int) ($entry['size'] ?? 0);
        }
    }
}
