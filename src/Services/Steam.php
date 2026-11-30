<?php

namespace WindingDuke77\DutcGames\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use RuntimeException;

/** Steam Workshop lookups through the public Steam Web API (no key needed). */
final class Steam
{
    private const API = 'https://api.steampowered.com/ISteamRemoteStorage';

    private const MAX_ITEMS = 1000;

    // An unpacked .gma is held in memory on its way to Wings.
    public const MAX_UNPACKED = 64 * 1048576;

    /**
     * Workshop ids from what a user typed: links (?id=123) or plain numbers, split by spaces, commas or lines.
     *
     * @return array{0: string[], 1: string[]} the ids, and the parts that were neither
     */
    public static function parseIds(string $input): array
    {
        $ids = [];
        $bad = [];
        foreach (preg_split('/[\s,;]+/', trim($input)) ?: [] as $part) {
            if (preg_match('/^\d{1,20}$/', $part)) {
                $ids[] = $part;
            } elseif (preg_match('~^https?://(?:www\.)?steamcommunity\.com/(?:sharedfiles|workshop)/filedetails/?\?(?:[^#]*&)?id=(\d{1,20})(?:[&#].*)?$~', $part, $match)) {
                $ids[] = $match[1];
            } elseif ($part !== '') {
                $bad[] = $part;
            }
        }

        return [array_values(array_unique($ids)), $bad];
    }

    /** @return string[] the ids written in a workshop.lua, in order; lines that are comments are left out */
    public static function luaIds(string $lua): array
    {
        $ids = [];
        foreach (preg_split('/\r\n|\r|\n/', $lua) ?: [] as $line) {
            if (!str_starts_with(ltrim($line), '--') && preg_match_all('/resource\.AddWorkshop\s*\(\s*["\']?(\d{1,20})["\']?\s*\)/', $line, $matches)) {
                array_push($ids, ...$matches[1]);
            }
        }

        return array_values(array_unique($ids));
    }

    /** @param array<string, string> $titles id => title */
    public static function workshopLua(array $titles, string $date): string
    {
        $lines = ["-- Players download these Workshop addons when they join. Written by the panel on $date.", ''];
        foreach ($titles as $id => $title) {
            $title = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', mb_scrub((string) $title, 'UTF-8')));
            $lines[] = 'resource.AddWorkshop("' . (int) $id . '")' . ($title !== '' ? ' -- ' . mb_strimwidth($title, 0, 100, '...') : '');
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Replaces collections by the items in them (one level of nested collections too).
     *
     * @param  string[]  $ids
     * @return string[]
     */
    public function expand(array $ids): array
    {
        $out = [];
        foreach ([0, 1] as $depth) {
            $children = $this->collections($ids);
            $next = [];
            foreach ($ids as $id) {
                if (!isset($children[$id])) {
                    $out[] = $id;
                    continue;
                }
                foreach ($children[$id] as $child) {
                    // filetype 0 is an item; anything else is a collection inside the collection.
                    if ($child['filetype'] === 0 || $depth === 1) {
                        $out[] = $child['id'];
                    } else {
                        $next[] = $child['id'];
                    }
                }
            }
            $ids = $next;
        }

        $out = array_values(array_unique($out));
        if (count($out) > self::MAX_ITEMS) {
            throw new InvalidArgumentException('That is more than ' . self::MAX_ITEMS . ' items. Use a smaller collection.');
        }

        return $out;
    }

    /**
     * @param  string[]  $ids
     * @return array<string, array<int, array{id: string, filetype: int}>> collection id => its children
     */
    private function collections(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 100) as $chunk) {
            $rows = $this->post('GetCollectionDetails', ['collectioncount' => count($chunk), 'publishedfileids' => $chunk], 'collectiondetails');
            foreach ($rows as $row) {
                if (($row['result'] ?? 0) === 1 && !empty($row['children'])) {
                    $out[(string) $row['publishedfileid']] = array_map(fn ($child) => ['id' => (string) $child['publishedfileid'], 'filetype' => (int) ($child['filetype'] ?? 0)], $row['children']);
                }
            }
        }

        return $out;
    }

    /**
     * @param  string[]  $ids
     * @return array<string, array{title: string, app: int, file_url: string, file_name: string, size: int}> found items only
     */
    public function details(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 100) as $chunk) {
            $rows = Cache::remember('dutc-games:steam:' . md5(implode(',', $chunk)), now()->addMinutes(30), fn () => $this->post('GetPublishedFileDetails', ['itemcount' => count($chunk), 'publishedfileids' => $chunk], 'publishedfiledetails'));
            foreach ($rows as $row) {
                if (($row['result'] ?? 0) === 1) {
                    $out[(string) $row['publishedfileid']] = [
                        'title' => (string) ($row['title'] ?? ''),
                        'app' => (int) ($row['consumer_app_id'] ?? 0),
                        'file_url' => (string) ($row['file_url'] ?? ''),
                        'file_name' => (string) ($row['filename'] ?? ''),
                        'size' => (int) ($row['file_size'] ?? 0),
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Garry's Mod's older uploads are LZMA-packed .gma files, which the game cannot load as they are, and Wings
     * cannot unpack LZMA. So they are unpacked here with xz. Valve adds bytes after the data, so xz's complaint
     * about the end is expected; the pack is checked for completeness instead.
     */
    public function unpackLegacyGma(string $url): string
    {
        $in = tempnam(sys_get_temp_dir(), 'dutc-gma-');

        try {
            Http::timeout(300)->withoutRedirecting()->sink($in)->get($url)->throw();
            if (filesize($in) > self::MAX_UNPACKED) {
                throw new RuntimeException('That Workshop file is too big to unpack on the panel.');
            }

            // head stops a file that unpacks to far more than its size could need from filling the panel's memory.
            $gma = Process::timeout(300)->run('xz --format=lzma --decompress --stdout --memlimit=256MiB ' . escapeshellarg($in) . ' | head -c ' . (self::MAX_UNPACKED + 1))->output();
        } finally {
            File::delete($in);
        }

        if (strlen($gma) > self::MAX_UNPACKED) {
            throw new RuntimeException('That Workshop file is too big to unpack on the panel.');
        }
        if (!LuaScanner::gmaComplete($gma)) {
            throw new RuntimeException('Could not unpack that old Workshop file (the panel needs the xz tool).');
        }

        return $gma;
    }

    /** @return array<int, array<string, mixed>> */
    private function post(string $method, array $form, string $key): array
    {
        return (array) Http::asForm()->timeout(20)->post(self::API . "/$method/v1/", $form)->throw()->json("response.$key", []);
    }
}
