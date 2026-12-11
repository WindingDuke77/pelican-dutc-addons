<?php

namespace WindingDuke77\DutcFiles\Services;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Illuminate\Support\Facades\Cache;
use Throwable;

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

    /** @return array{folders: array<int, array{path: string, size: int}>, files: array<int, array{path: string, size: int}>, total: int, count: int, unread: int, notes: array<int, string>, at: string} */
    private function walk(Server $server, string $folder): array
    {
        $daemon = (new DaemonFileRepository())->setServer($server);
        $started = microtime(true);
        $root = rtrim($folder, '/');
        $files = $folders = $notes = [];
        $items = $unread = 0;
        $queue = [[$root, 0]];

        while ($queue) {
            if ($items >= self::MAX_ITEMS) {
                $notes[] = 'Stopped after ' . number_format(self::MAX_ITEMS) . ' files and folders.';
                break;
            }
            if (microtime(true) - $started > self::MAX_SECONDS) {
                $notes[] = 'Stopped after ' . self::MAX_SECONDS . ' seconds.';
                break;
            }

            [$path, $depth] = array_shift($queue);
            try {
                $entries = $daemon->getDirectory($path === '' ? '/' : $path);
            } catch (Throwable $exception) {
                if ($path === $root) {
                    throw $exception; // the node did not answer at all
                }
                $unread++;

                continue;
            }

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
}
