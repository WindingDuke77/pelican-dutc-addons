<?php

namespace WindingDuke77\DutcFiles\Services;

use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonFileRepository;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use InvalidArgumentException;
use WindingDuke77\DutcFiles\Models\GitRepo;
use RuntimeException;
use Throwable;

/**
 * Git for the file manager without git on the server: Wings downloads the repository's archive
 * from GitHub, GitLab or Codeberg and unpacks it.
 * shortcut: public repositories and branches only, no history and no submodules. A real clone would
 * need git inside the server's container or on the node.
 */
final class GitImporter
{
    private const SEGMENT = '/^[A-Za-z0-9._-]+$/';

    private const BRANCH = '/^[A-Za-z0-9._-]+(\/[A-Za-z0-9._-]+)*$/';

    /** @return array{archive: string, name: string}|null */
    public static function parse(string $url, string $branch): ?array
    {
        $parts = parse_url(trim($url));

        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['port']) || isset($parts['query'])) {
            return null;
        }

        if (!preg_match(self::BRANCH, $branch) || str_contains($branch, '..')) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', (string) preg_replace('/\.git$/', '', $parts['path'] ?? ''))));

        foreach ($segments as $segment) {
            if (!preg_match(self::SEGMENT, $segment) || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        if (count($segments) < 2) {
            return null;
        }

        $ref = implode('/', array_map('rawurlencode', explode('/', $branch)));
        $name = end($segments);

        return match (strtolower($parts['host'])) {
            'github.com', 'www.github.com' => count($segments) === 2
                ? ['archive' => "https://codeload.github.com/{$segments[0]}/{$segments[1]}/zip/refs/heads/{$ref}", 'name' => $name]
                : null,
            'gitlab.com' => ['archive' => 'https://gitlab.com/' . implode('/', $segments) . "/-/archive/{$ref}/{$name}-" . str_replace('/', '-', $branch) . '.zip', 'name' => $name],
            'codeberg.org' => count($segments) === 2
                ? ['archive' => "https://codeberg.org/{$segments[0]}/{$segments[1]}/archive/{$ref}.zip", 'name' => $name]
                : null,
            default => null,
        };
    }

    /** @return string the new folder's path */
    public function clone(Server $server, string $parent, string $url, string $branch, ?string $folder = null): string
    {
        $source = self::parse($url, $branch) ?? throw new InvalidArgumentException('Use a public GitHub, GitLab or Codeberg repository address and a branch name.');
        $folder = trim((string) $folder) ?: $source['name'];

        if (!preg_match(self::SEGMENT, $folder)) {
            throw new InvalidArgumentException('Folder names can use letters, numbers, dots, dashes and underscores.');
        }

        // The saved path column holds 700 characters; check before downloading anything.
        if (mb_strlen(join_paths($parent, $folder)) > 700) {
            throw new InvalidArgumentException('That folder path is too long. Clone into a folder nearer the top.');
        }

        $daemon = $this->daemon($server);

        if (collect($daemon->getDirectory($parent))->pluck('name')->contains($folder)) {
            throw new RuntimeException("Something called {$folder} is already in this folder.");
        }

        $extracted = $this->download($server, $daemon, $source['archive'], $parent);

        try {
            $daemon->renameFiles($parent, [['from' => $extracted, 'to' => $folder]]);
        } catch (Throwable $exception) {
            // Something took the name since the check above; do not leave the hidden copy behind.
            $daemon->deleteFiles($parent, [$extracted]);

            throw $exception;
        }

        $path = join_paths($parent, $folder);
        GitRepo::query()->updateOrCreate(['server_id' => $server->id, 'path' => $path], ['url' => trim($url), 'branch' => $branch]);

        return $path;
    }

    /** Replaces the folder with the latest copy; the old copy goes to the trash so local edits can be restored. */
    public function pull(Server $server, GitRepo $repo, ?User $user = null): void
    {
        $source = self::parse($repo->url, $repo->branch) ?? throw new InvalidArgumentException('The saved repository address is no longer valid.');
        $parent = dirname($repo->path);
        $name = basename($repo->path);
        $daemon = $this->daemon($server);

        $extracted = $this->download($server, $daemon, $source['archive'], $parent);

        try {
            app(Trash::class)->moveToTrash($server, $parent, [$name], $user);
        } catch (Throwable $exception) {
            $daemon->deleteFiles($parent, [$extracted]);

            throw $exception;
        }

        $daemon->renameFiles($parent, [['from' => $extracted, 'to' => $name]]);
        $repo->touch();
    }

    /**
     * Downloads and unpacks inside a fresh temporary folder, so nothing already in $parent can be overwritten,
     * then moves the unpacked folder out under a new unique name.
     *
     * @return string the name, inside $parent, of the unpacked repository folder
     */
    private function download(Server $server, DaemonFileRepository $daemon, string $archiveUrl, string $parent): string
    {
        $temp = '.dutc-git-' . Str::lower(Str::random(12));
        $tempPath = join_paths($parent, $temp);
        $daemon->createDirectory($temp, $parent);

        try {
            try {
                self::slowDaemon($server)->pull($archiveUrl, $tempPath, ['filename' => 'archive.zip', 'foreground' => true]);
            } catch (Throwable $exception) {
                throw new RuntimeException('Could not download that repository. Check the address, that it is public, and the branch name (often main or master).', previous: $exception);
            }

            $daemon->decompressFile($tempPath, 'archive.zip');
            $daemon->deleteFiles($tempPath, ['archive.zip']);

            $unpacked = collect($daemon->getDirectory($tempPath))->pluck('name')->values();
            if ($unpacked->count() !== 1) {
                throw new RuntimeException('The download did not unpack into a single folder, so nothing was changed.');
            }

            $out = $temp . '-src';
            $daemon->renameFiles($parent, [['from' => $temp . '/' . $unpacked->first(), 'to' => $out]]);

            return $out;
        } finally {
            $daemon->deleteFiles($parent, [$temp]);
        }
    }

    private function daemon(Server $server): DaemonFileRepository
    {
        return (new DaemonFileRepository())->setServer($server);
    }

    /**
     * Wings answers a foreground pull only when the download has finished, and Pelican's default 15 second
     * timeout gave up on big repositories while Wings was still writing. 300 matches fastcgi_read_timeout
     * in Pelican's nginx guide. The same helper is in DUTC Games' Mod Library, so the add-ons stay independent.
     */
    public static function slowDaemon(Server $server): DaemonFileRepository
    {
        return (new class extends DaemonFileRepository {
            public function getHttpClient(array $headers = []): PendingRequest
            {
                return parent::getHttpClient($headers)->timeout(300);
            }
        })->setServer($server);
    }
}
