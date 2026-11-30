<?php

namespace WindingDuke77\DutcGames\Jobs;

use App\Models\Server;
use GuzzleHttp\Psr7\StreamWrapper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcGames\Games;
use WindingDuke77\DutcGames\Models\Run;

/**
 * Copies a Source server's downloadable content (maps, materials and so on) to the FastDL bucket, in a folder
 * named after the server. Only new or changed files are sent; files deleted on the server are deleted there.
 * shortcut: files go up as they are, not as .bz2 (PHP here has no bzip2); compress maps on the server first if you want smaller downloads.
 */
class SyncFastDl implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $serverId) {}

    public static function configured(): bool
    {
        return filled(config('dutc-games.fastdl.disk.bucket')) && preg_match('~^https?://[^\s"]+$~', (string) config('dutc-games.fastdl.public_url'));
    }

    public function handle(): void
    {
        $this->sync(Storage::build((array) config('dutc-games.fastdl.disk')));
    }

    public function sync(Filesystem $disk): void
    {
        $server = Server::query()->findOrFail($this->serverId);
        $config = (array) config('dutc-games.fastdl');
        $daemon = Games::daemon($server, 600);

        $game = collect((array) ($config['game_folders'] ?? []))->first(fn ($folder) => is_string($folder) && Games::safeName($folder) && Games::isFolder($daemon, $folder))
            ?? throw new RuntimeException('No game folder found (looked for ' . implode(', ', (array) ($config['game_folders'] ?? [])) . ').');

        $maxBytes = (int) ($config['max_file_mb'] ?? 200) * 1048576;
        $queue = array_values(array_filter((array) ($config['folders'] ?? []), fn ($folder) => is_string($folder) && Games::safePath($folder)));
        $files = [];
        $tooBig = 0;

        while (($path = array_shift($queue)) !== null) {
            foreach (Games::list($daemon, "$game/$path") as $entry) {
                $name = (string) ($entry['name'] ?? '');
                if (!Games::safeName($name) || str_starts_with($name, '.') || ($entry['symlink'] ?? false)) {
                    continue;
                }
                if (!($entry['file'] ?? false)) {
                    $queue[] = "$path/$name";
                } elseif ((int) ($entry['size'] ?? 0) > $maxBytes) {
                    $tooBig++;
                } else {
                    $files["$path/$name"] = ($entry['size'] ?? 0) . ':' . ($entry['modified'] ?? '');
                }
            }
        }

        $before = (array) (Run::for($this->serverId, 'fastdl')?->data['files'] ?? []);
        $prefix = $server->uuid_short;
        $uploaded = 0;
        $done = [];

        try {
            foreach ($files as $path => $signature) {
                if (($before[$path] ?? null) !== $signature) {
                    $response = $daemon->getHttpClient()->withOptions(['stream' => true])
                        ->get("/api/servers/{$server->uuid}/files/contents", ['file' => "/$game/$path"])
                        ->throw(); // else a node error page would be uploaded as the file
                    $disk->writeStream("$prefix/$path", StreamWrapper::getResource($response->toPsrResponse()->getBody()));
                    $uploaded++;
                }
                $done[$path] = $signature;
            }

            $removed = 0;
            foreach (array_diff_key($before, $files) as $path => $signature) {
                $disk->delete("$prefix/$path");
                $removed++;
            }
        } catch (Throwable $exception) {
            // Remember what did go up, and the old state of the rest, so the next sync carries on from here.
            Run::finish($this->serverId, 'fastdl', ['game' => $game, 'files' => $done + array_diff_key($before, $done)], self::stopped($exception));

            return;
        }

        Run::finish($this->serverId, 'fastdl', ['game' => $game, 'files' => $files, 'uploaded' => $uploaded, 'removed' => $removed, 'too_big' => $tooBig]);
    }

    public function failed(Throwable $exception): void
    {
        try {
            Run::finish($this->serverId, 'fastdl', null, self::stopped($exception));
        } catch (Throwable) {
            // The server was deleted while it was syncing.
        }
    }

    /** Shown on the FastDL page; Pelican's own text for a node that does not answer means nothing to an owner. */
    private static function stopped(Throwable $exception): string
    {
        return 'The sync stopped: ' . ($exception instanceof ConnectionException ? 'the node did not answer. Try again when the server\'s node is back.' : $exception->getMessage());
    }
}
