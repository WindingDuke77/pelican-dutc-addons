<?php

namespace WindingDuke77\DutcGames\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Hytale mods on CurseForge, through its API with the panel's key (never shown or logged here). */
final class CurseForge
{
    private const API = 'https://api.curseforge.com/v1';

    // CurseForge's search stops at 10,000 results.
    private const MAX_RESULTS = 10000;

    public static function configured(): bool
    {
        return filled(config('dutc-games.hytale.curseforge_api_key'));
    }

    private function http(): PendingRequest
    {
        if (!self::configured()) {
            throw new RuntimeException('The panel has no CurseForge API key. Ask the admin to add one.');
        }

        return Http::baseUrl(self::API)->withHeaders(['x-api-key' => (string) config('dutc-games.hytale.curseforge_api_key')])->acceptJson()->timeout(20);
    }

    /** @return int[] the CurseForge classes (Mods and so on) this panel installs */
    public static function classes(): array
    {
        return array_map('intval', array_keys((array) config('dutc-games.hytale.classes')));
    }

    /** @return array{items: array<int, array<string, mixed>>, total: int} */
    public function search(string $query, int $page, int $perPage): array
    {
        $index = ($page - 1) * $perPage;
        if ($index + $perPage > self::MAX_RESULTS) {
            return ['items' => [], 'total' => self::MAX_RESULTS];
        }

        $classes = self::classes();
        $params = ['gameId' => (int) config('dutc-games.hytale.curseforge_game_id'), 'searchFilter' => $query, 'sortField' => 2, 'sortOrder' => 'desc', 'index' => $index, 'pageSize' => $perPage]
            + (count($classes) === 1 ? ['classId' => $classes[0]] : []);

        $json = Cache::remember('dutc-games:curseforge:search:' . md5(json_encode($params)), now()->addMinutes(10), fn () => (array) $this->http()->get('/mods/search', $params)->throw()->json());

        $items = array_values(array_filter(array_map([self::class, 'project'], (array) ($json['data'] ?? [])), fn ($project) => $project && in_array($project['class'], $classes, true)));

        return ['items' => $items, 'total' => min(self::MAX_RESULTS, (int) ($json['pagination']['totalCount'] ?? 0))];
    }

    /**
     * @param  int[]  $ids
     * @return array<int, array<string, mixed>> project id => project
     */
    public function projects(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        $json = Cache::remember('dutc-games:curseforge:mods:' . md5(implode(',', $ids)), now()->addMinutes(10), fn () => (array) $this->http()->post('/mods', ['modIds' => array_values($ids)])->throw()->json());

        return collect((array) ($json['data'] ?? []))->map([self::class, 'project'])->filter()->keyBy('id')->all();
    }

    /** @return array<string, mixed>|null the parts of a CurseForge project this plugin uses */
    public static function project(mixed $raw): ?array
    {
        if (!is_array($raw) || !isset($raw['id'], $raw['name'])) {
            return null;
        }

        $url = (string) ($raw['links']['websiteUrl'] ?? '');

        return [
            'id' => (int) $raw['id'],
            'name' => (string) $raw['name'],
            'summary' => (string) ($raw['summary'] ?? ''),
            'author' => (string) ($raw['authors'][0]['name'] ?? ''),
            'class' => (int) ($raw['classId'] ?? 0),
            'url' => str_starts_with($url, 'https://www.curseforge.com/') ? $url : '',
            'file' => self::newestFile((array) ($raw['latestFiles'] ?? [])),
        ];
    }

    /**
     * The newest file that can still be downloaded. "url" is null when the author only allows downloads from
     * the CurseForge website.
     *
     * @return array{id: int, name: string, label: string, url: ?string}|null
     */
    public static function newestFile(array $files): ?array
    {
        $files = array_filter($files, fn ($file) => is_array($file) && isset($file['id'], $file['fileName']) && ($file['isAvailable'] ?? true));
        usort($files, fn ($a, $b) => strcmp((string) ($b['fileDate'] ?? ''), (string) ($a['fileDate'] ?? '')));
        $file = $files[0] ?? null;

        return $file ? [
            'id' => (int) $file['id'],
            'name' => (string) $file['fileName'],
            'label' => (string) ($file['displayName'] ?? $file['fileName']),
            'url' => isset($file['downloadUrl']) ? (string) $file['downloadUrl'] : null,
        ] : null;
    }
}
