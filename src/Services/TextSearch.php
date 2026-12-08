<?php

namespace WindingDuke77\DutcFiles\Services;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Closure;
use Throwable;

/**
 * Finds text inside a server's files. Wings only searches file names, so the panel walks the folders and reads each
 * text file itself, within limits that keep one search to about a minute.
 */
class TextSearch
{
    public const MAX_DEPTH = 8;

    public const MAX_FILES = 400;

    public const MAX_MATCHES = 200;

    public const MAX_BYTES = 512 * 1024;

    public const MAX_SECONDS = 45;

    public const EXTENSIONS = [
        'cfg', 'conf', 'config', 'ini', 'json', 'json5', 'jsonc', 'yml', 'yaml', 'toml', 'properties', 'txt', 'env',
        'lua', 'js', 'mjs', 'cjs', 'ts', 'cs', 'java', 'kt', 'py', 'sh', 'bat', 'cmd', 'ps1', 'xml', 'html', 'htm',
        'css', 'scss', 'md', 'sql', 'php', 'rb', 'go', 'rs', 'vdf', 'acf', 'mcmeta', 'snbt', 'csv', 'tsv', 'nut',
    ];

    /** Big folders that hold no settings worth searching. */
    public const SKIP_FOLDERS = ['.dutc-trash', '.git', 'node_modules', 'cache', 'logs', 'libraries', 'versions', 'crash-reports'];

    public static function wantsFolder(string $name): bool
    {
        $name = strtolower($name);

        return !in_array($name, self::SKIP_FOLDERS, true) && !str_starts_with($name, 'world');
    }

    public static function wantsFile(string $name, int $size): bool
    {
        return $size <= self::MAX_BYTES && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /** A test for one line, or null when $regex is on and the pattern is not valid. */
    public static function matcher(string $needle, bool $regex): ?Closure
    {
        if (!$regex) {
            return fn (string $line): bool => mb_stripos($line, $needle) !== false;
        }

        $pattern = '~' . str_replace('~', '\~', $needle) . '~iu';
        if (@preg_match($pattern, '') === false) {
            return null;
        }

        return fn (string $line): bool => @preg_match($pattern, $line) === 1;
    }

    /** @return array<int, array{line: int, text: string}> the matching lines, at most $limit, cut to 200 characters */
    public static function matchLines(string $content, Closure $matches, int $limit): array
    {
        $found = [];
        foreach (preg_split('/\R/', $content) ?: [] as $number => $line) {
            if (count($found) >= $limit) {
                break;
            }
            if ($matches($line)) {
                $found[] = ['line' => $number + 1, 'text' => mb_strimwidth(trim($line), 0, 200, '...')];
            }
        }

        return $found;
    }

    /**
     * @return array{results: array<int, array{file: string, line: int, text: string}>, files: int, skipped: int, stopped: ?string}
     */
    public function run(Server $server, string $folder, Closure $matches): array
    {
        $daemon = (new DaemonFileRepository())->setServer($server);
        $started = microtime(true);
        $results = [];
        $files = $skipped = 0;
        $stopped = null;
        $queue = [[rtrim($folder, '/') ?: '', 0]];

        while ($queue && $stopped === null) {
            [$path, $depth] = array_shift($queue);

            foreach ($daemon->getDirectory($path === '' ? '/' : $path) as $entry) {
                $name = (string) ($entry['name'] ?? '');
                if ($name === '' || !empty($entry['symlink'])) {
                    continue;
                }
                $full = $path . '/' . $name;

                if (empty($entry['file'])) {
                    if ($depth + 1 < self::MAX_DEPTH && self::wantsFolder($name)) {
                        $queue[] = [$full, $depth + 1];
                    }

                    continue;
                }

                if (!self::wantsFile($name, (int) ($entry['size'] ?? 0))) {
                    continue;
                }

                $stopped = match (true) {
                    $files >= self::MAX_FILES => 'Stopped after ' . self::MAX_FILES . ' files.',
                    microtime(true) - $started > self::MAX_SECONDS => 'Stopped after ' . self::MAX_SECONDS . ' seconds.',
                    default => null,
                };
                if ($stopped) {
                    break;
                }

                $files++;
                try {
                    $content = (string) $daemon->getContent($full, self::MAX_BYTES);
                } catch (Throwable) {
                    $skipped++;

                    continue;
                }
                if (str_contains($content, "\0")) {
                    continue; // binary, whatever its name says
                }

                foreach (self::matchLines($content, $matches, self::MAX_MATCHES - count($results)) as $hit) {
                    $results[] = ['file' => $full] + $hit;
                }
                if (count($results) >= self::MAX_MATCHES) {
                    $stopped = 'Stopped at ' . self::MAX_MATCHES . ' matches.';
                    break;
                }
            }
        }

        return ['results' => $results, 'files' => $files, 'skipped' => $skipped, 'stopped' => $stopped];
    }
}
