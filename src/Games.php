<?php

namespace WindingDuke77\DutcGames;

use App\Enums\ContainerStatus;
use App\Models\Egg;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

/** Shared rules: which egg gets which tool, and safe paths, addresses and file access through Wings. */
final class Games
{
    /** @param array{names?: string[], tags?: string[], features?: string[]} $rule */
    public static function eggFits(array $rule, string $name, array $tags, array $features): bool
    {
        foreach ($rule['names'] ?? [] as $wanted) {
            // Whole words only, so "Rust" does not catch "Trust".
            if ($wanted !== '' && preg_match('/(?<![\pL\pN])' . preg_quote($wanted, '/') . '(?![\pL\pN])/iu', $name)) {
                return true;
            }
        }

        $lower = fn (array $values) => array_map(fn ($value) => mb_strtolower((string) $value), $values);

        return (bool) array_intersect($lower($rule['tags'] ?? []), $lower($tags))
            || (bool) array_intersect($lower($rule['features'] ?? []), $lower($features));
    }

    public static function fits(string $tool, ?Egg $egg): bool
    {
        return $egg && self::eggFits((array) config("dutc-games.$tool"), (string) $egg->name, (array) $egg->tags, (array) $egg->inherit_features);
    }

    /** A relative path inside the server folder: no climbing out, no absolute paths, no odd characters. */
    public static function safePath(string $path): bool
    {
        return $path !== '' && !preg_match('~(^|/)\.\.?(/|$)|^/|\\\\|[\x00-\x1f]|//~', $path);
    }

    /** One file or folder name, as it may be saved on the server. */
    public static function safeName(string $name): bool
    {
        return $name !== '' && $name !== '.' && $name !== '..' && strlen($name) <= 200 && !preg_match('~[/\\\\\x00-\x1f]~', $name);
    }

    /** https only, no credentials or port, and the host is one of $hosts or below one of them. */
    public static function allowedUrl(?string $url, array $hosts): bool
    {
        $parts = parse_url((string) $url);
        $host = strtolower($parts['host'] ?? '');

        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }

        foreach ($hosts as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Wings answers a foreground pull or a big read only when it has finished, and Pelican's default 15 seconds
     * is too short for that. 300 matches fastcgi_read_timeout in Pelican's nginx guide.
     */
    public static function daemon(Server $server, int $timeout = 300): DaemonFileRepository
    {
        $repository = new class extends DaemonFileRepository {
            public int $timeout = 300;

            public function getHttpClient(array $headers = []): PendingRequest
            {
                return parent::getHttpClient($headers)->timeout($this->timeout);
            }
        };
        $repository->timeout = $timeout;

        return $repository->setServer($server);
    }

    /** @return array<int, array<string, mixed>> the folder's entries, or [] when it does not exist */
    public static function list(DaemonFileRepository $daemon, string $path): array
    {
        try {
            $entries = $daemon->getDirectory('/' . ltrim($path, '/'));
        } catch (RequestException $exception) {
            // A missing folder is a normal answer; anything else (node down, no access) is not.
            if ($exception->response->status() === 404) {
                return [];
            }

            throw $exception;
        }

        return is_array($entries) ? array_values(array_filter($entries, 'is_array')) : [];
    }

    public static function isFolder(DaemonFileRepository $daemon, string $path): bool
    {
        $parent = dirname($path) === '.' ? '' : dirname($path);

        return collect(self::list($daemon, $parent))->contains(fn ($entry) => ($entry['name'] ?? null) === basename($path) && !($entry['file'] ?? true));
    }

    /** Creates each missing folder along $path. */
    public static function makeFolders(DaemonFileRepository $daemon, string $path): void
    {
        $done = '';
        foreach (explode('/', trim($path, '/')) as $part) {
            if (!collect(self::list($daemon, $done))->contains(fn ($entry) => ($entry['name'] ?? null) === $part)) {
                $daemon->createDirectory($part, '/' . $done);
            }
            $done = ltrim("$done/$part", '/');
        }
    }

    /** Asks Wings now (not the panel's 15 second cache), so a server started a moment ago counts as running. */
    public static function requireStopped(Server $server): void
    {
        $state = app(DaemonServerRepository::class)->setServer($server)->getState();

        if ($state !== ContainerStatus::Offline) {
            throw new RuntimeException($state === null ? 'The node did not answer. Try again in a minute.' : 'Stop the server first.');
        }
    }
}
