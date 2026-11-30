<?php

namespace WindingDuke77\DutcServers\Backups;

use App\Exceptions\DisplayException;
use App\Models\Backup;
use App\Models\User;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Services\Backups\DownloadLinkService;
use GuzzleHttp\Psr7\PumpStream;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;
use WindingDuke77\DutcServers\Jobs\ReadBackup;

/** Backup Explorer: the file list of a backup archive, and restoring one file or folder from it. */
final class BackupFiles
{
    /**
     * Backup drivers whose download link serves the .tar.gz itself: Wings (stored on the node) and S3. Drivers added
     * by other plugins are not explored, as their links may not.
     */
    public const DRIVERS = ['wings', 's3'];

    public static function supports(Backup $backup): bool
    {
        return in_array($backup->backupHost?->schema, self::DRIVERS, true);
    }

    /** A plain path inside the server folder ('' is the top), without ./ or outer slashes; null if it could climb out. */
    public static function clean(string $path): ?string
    {
        if (str_contains($path, "\0") || str_contains($path, '\\')) {
            return null;
        }

        $parts = array_filter(explode('/', $path), fn (string $part) => $part !== '' && $part !== '.');

        return in_array('..', $parts, true) ? null : implode('/', $parts);
    }

    /** Where an archive entry goes when $source is restored, from $source's own name down; null if it is not $source or inside it. */
    public static function relative(string $source, string $entry): ?string
    {
        return $entry === $source || str_starts_with($entry, "$source/") ? basename($source) . substr($entry, strlen($source)) : null;
    }

    /**
     * Each folder's items. Folders the archive leaves out are added, and a folder's size is everything in it.
     * Links, devices and paths that could climb out of the server folder are left out, as is Pelican's .pelicanconfig.
     *
     * @param  iterable<array{path: string, type: string, size: int, mtime: int}>  $entries
     * @return array<string, array<string, array{0: bool, 1: int, 2: int}>> folder => name => [is a folder, size, modified]
     */
    public static function index(iterable $entries, int $max): array
    {
        $tree = ['' => []];
        $count = 0;

        foreach ($entries as $entry) {
            $path = self::clean($entry['path']);
            if (!$path || $path === '.pelicanconfig' || $entry['type'] === 'other') {
                continue;
            }

            if (++$count > $max) {
                throw new DisplayException('This backup has more than ' . number_format($max) . ' files and folders, too many to list.');
            }

            $segments = explode('/', $path);
            $last = count($segments) - 1;
            $size = $entry['type'] === 'dir' ? 0 : $entry['size'];
            $folder = '';

            foreach ($segments as $i => $name) {
                $isFolder = $i < $last || $entry['type'] === 'dir';
                $item = $tree[$folder][$name] ?? [$isFolder, 0, 0];
                $item[1] += $size;
                $item[2] = max($item[2], $entry['mtime']);
                $tree[$folder][$name] = $item;

                $folder = $folder === '' ? $name : "$folder/$name";
                if ($isFolder) {
                    $tree[$folder] ??= [];
                }
            }
        }

        return $tree;
    }

    /**
     * The backup's listing, why it could not be read, or null while it is being read (started here if needed).
     *
     * @return array<string, array<string, array{0: bool, 1: int, 2: int}>>|string|null
     */
    public static function tree(Backup $backup, User $user): array|string|null
    {
        $key = self::cacheKey($backup);

        if (is_array($tree = Cache::get($key))) {
            return $tree;
        }

        if (is_string($error = Cache::get("$key.error"))) {
            return $error;
        }

        // One read per backup at a time, however many people have it open.
        if (Cache::add("$key.reading", true, ReadBackup::TIMEOUT)) {
            ReadBackup::dispatch($backup->id, $user->id);
        }

        return null;
    }

    public static function cacheKey(Backup $backup): string
    {
        return "dutc-servers.backup.{$backup->uuid}";
    }

    /** Streams the archive through Pelican's own download link for this user. */
    public static function open(Backup $backup, User $user): TarReader
    {
        $url = app(DownloadLinkService::class)->handle($backup, $user);
        $body = Http::timeout(ReadBackup::TIMEOUT)->connectTimeout(10)->withOptions(['stream' => true, 'read_timeout' => 120])
            ->get($url)->throw()->toPsrResponse()->getBody();

        return new TarReader(fn (): string => $body->eof() ? '' : $body->read(8192));
    }

    /**
     * Restores $source (a file or folder in the backup) into $folder on the live server. Everything is written into a
     * hidden folder first and moved into place at the end, so a failure leaves the live files as they were, and
     * something already there is only replaced when $replace is true.
     */
    public static function restore(Backup $backup, User $user, string $source, string $folder, bool $replace): void
    {
        $server = $backup->server;
        $daemon = (new DaemonFileRepository())->setServer($server);
        $name = basename($source);
        $place = self::clean("$folder/$name");
        $temp = '.dutc-restore-' . Str::lower(Str::random(12));

        $daemon->createDirectory($temp, '/');

        try {
            $reader = self::open($backup, $user);
            $found = false;

            foreach ($reader->entries() as $entry) {
                $path = self::clean($entry['path']);
                $relative = $path === null || $entry['type'] === 'other' ? null : self::relative($source, $path);
                if ($relative === null) {
                    continue;
                }

                $found = true;
                $to = "$temp/$relative";

                if ($entry['type'] === 'dir') {
                    $daemon->createDirectory(basename($to), dirname($to));

                    continue;
                }

                // Streamed straight from the download to the node; Wings makes the folders above it.
                self::slowDaemon($daemon)
                    ->withQueryParameters(['file' => $to])
                    ->withBody(new PumpStream(fn (int $length) => ($chunk = $reader->data($length)) === '' ? false : $chunk, ['size' => $entry['size']]), 'application/octet-stream')
                    ->post("/api/servers/{$server->uuid}/files/write");

                if ($path === $source) {
                    break; // a single file, and it is complete
                }
            }

            if (!$found) {
                throw new DisplayException("/$source is not in this backup.");
            }

            $exists = self::exists($daemon, $folder, $name);
            if ($exists && !$replace) {
                throw new DisplayException("Something called $name is already in /$folder, so nothing was changed.");
            }

            // The old copy waits in the hidden folder until the new one is in place, and is deleted with it.
            if ($exists) {
                $daemon->renameFiles('/', [['from' => $place, 'to' => "$temp/$name.previous"]]);
            }

            try {
                $daemon->renameFiles('/', [['from' => "$temp/$name", 'to' => $place]]);
            } catch (Throwable $exception) {
                if ($exists) {
                    $daemon->renameFiles('/', [['from' => "$temp/$name.previous", 'to' => $place]]);
                }

                throw $exception;
            }
        } finally {
            $daemon->deleteFiles('/', [$temp]);
        }
    }

    /** Whether $folder on the live server has something called $name (a missing folder has nothing). */
    public static function exists(DaemonFileRepository $daemon, string $folder, string $name): bool
    {
        try {
            $files = $daemon->getDirectory($folder === '' ? '/' : $folder);
        } catch (RequestException $exception) {
            if ($exception->response->status() === 404) {
                return false;
            }

            throw $exception;
        }

        return collect($files)->contains(fn ($file) => ($file['name'] ?? null) === $name);
    }

    /** Pelican's 15 second node timeout is too short for writing a large file. */
    private static function slowDaemon(DaemonFileRepository $daemon): PendingRequest
    {
        return $daemon->getHttpClient()->timeout(ReadBackup::TIMEOUT);
    }
}
