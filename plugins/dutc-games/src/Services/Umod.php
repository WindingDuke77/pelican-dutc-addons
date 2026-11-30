<?php

namespace WindingDuke77\DutcGames\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Rust plugins on uMod (umod.org). Each plugin is one .cs file named after the plugin. */
final class Umod
{
    private const SEARCH = 'https://umod.org/plugins/search.json';

    public const PER_PAGE = 10;

    /** @return array{items: array<int, array<string, string>>, total: int} */
    public function search(string $query, int $page): array
    {
        $json = Cache::remember('dutc-games:umod:search:' . md5("$query|$page"), now()->addMinutes(10), fn () => (array) Http::timeout(15)->acceptJson()
            ->get(self::SEARCH, ['query' => $query, 'page' => $page, 'sort' => 'downloads', 'sortdir' => 'desc', 'categories' => ['rust']])
            ->throw()->json());

        return ['items' => array_values(array_filter(array_map([self::class, 'plugin'], (array) ($json['data'] ?? [])))), 'total' => (int) ($json['total'] ?? 0)];
    }

    /**
     * The uMod entry for each plugin name, or null when uMod has none.
     *
     * @param  string[]  $names
     * @return array<string, array<string, string>|null>
     */
    public function find(array $names): array
    {
        $out = [];
        $missing = [];
        foreach ($names as $name) {
            $cached = Cache::get("dutc-games:umod:plugin:$name");
            if ($cached === null) {
                $missing[] = $name;
            } else {
                $out[$name] = $cached ?: null;
            }
        }

        // A few at a time, so a server with many plugins does not flood uMod.
        foreach (array_chunk($missing, 8) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => array_map(fn ($name) => $pool->as($name)->timeout(15)->acceptJson()
                ->get(self::SEARCH, ['query' => $name, 'categories' => ['rust']]), $chunk));

            foreach ($chunk as $name) {
                $response = $responses[$name] ?? null;
                if (!$response instanceof Response || !$response->successful()) {
                    $out[$name] = null;
                    continue;
                }
                $found = collect((array) $response->json('data', []))->map([self::class, 'plugin'])->first(fn ($plugin) => $plugin && $plugin['name'] === $name);
                Cache::put("dutc-games:umod:plugin:$name", $found ?: [], now()->addMinutes(30));
                $out[$name] = $found ?: null;
            }
        }

        return $out;
    }

    /** @return array<string, string>|null a uMod plugin, or null when its name or download is not the usual shape */
    public static function plugin(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $name = (string) ($raw['name'] ?? '');
        if (!self::validName($name) || ($raw['download_url'] ?? '') !== "https://umod.org/plugins/$name.cs") {
            return null;
        }

        return [
            'name' => $name,
            'title' => (string) ($raw['title'] ?? $name),
            'author' => (string) ($raw['author'] ?? ''),
            'description' => (string) ($raw['description'] ?? ''),
            'version' => (string) ($raw['latest_release_version'] ?? ''),
            'url' => str_starts_with((string) ($raw['url'] ?? ''), 'https://umod.org/') ? (string) $raw['url'] : '',
            'download' => "https://umod.org/plugins/$name.cs",
        ];
    }

    public static function validName(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_]{1,100}$/', $name);
    }

    /** The version in a plugin's [Info("Title", "Author", "1.2.3")] line. */
    public static function infoVersion(string $code): ?string
    {
        return preg_match('/\[Info\s*\(\s*"(?:[^"\\\\]|\\\\.)*"\s*,\s*"(?:[^"\\\\]|\\\\.)*"\s*,\s*"?(\d+(?:\.\d+){0,3})"?\s*\)/', $code, $match) ? $match[1] : null;
    }
}
