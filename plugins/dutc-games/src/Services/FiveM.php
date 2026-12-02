<?php

namespace WindingDuke77\DutcGames\Services;

use App\Models\Server;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcGames\Games;

/** FXServer builds for Linux from Cfx.re, installed the way the FiveM egg does it. */
final class FiveM
{
    private const BUILD = '~^https://runtime\.fivem\.net/artifacts/fivem/build_proot_linux/master/(\d{1,7})-([0-9a-f]{40})/fx\.tar\.xz$~';

    /** Where Cfx.re keeps new builds (since late 2026). These addresses do not hold the build number. */
    private const NEW_BUILD = '~^https://cfx-downloads\.akamaized\.net/prod/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}/fx\.tar\.xz$~';

    /** The address of a build, from its address or its "number-hash" name; null for anything else. */
    public static function buildUrl(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('/^\d{1,7}-[0-9a-f]{40}$/', $input)) {
            $input = "https://runtime.fivem.net/artifacts/fivem/build_proot_linux/master/$input/fx.tar.xz";
        }

        return preg_match(self::BUILD, $input) || preg_match(self::NEW_BUILD, $input) ? $input : null;
    }

    /** The number in an old address; 0 for a new one, whose number only the lists tell. */
    public static function buildNumber(string $url): int
    {
        return preg_match(self::BUILD, $url, $match) ? (int) $match[1] : 0;
    }

    /**
     * Recommended, latest, optional and critical from Cfx.re's changelog service, plus the recent builds its
     * download page lists. Several names can share one build.
     *
     * @return array<int, array{build: int, url: string, labels: string[]}> newest first
     */
    public function builds(): array
    {
        return Cache::remember('dutc-games:fivem:builds', now()->addMinutes(10), function () {
            $builds = [];
            $add = function (?string $url, ?string $label, int $number) use (&$builds) {
                $url = self::buildUrl((string) $url);
                $number = $url ? self::buildNumber($url) ?: $number : 0;
                if ($number > 0) {
                    $builds[$number] ??= ['build' => $number, 'url' => $url, 'labels' => []];
                    if ($label && !in_array($label, $builds[$number]['labels'], true)) {
                        $builds[$number]['labels'][] = $label;
                    }
                }
            };

            $channels = (array) Http::timeout(15)->get('https://changelogs-live.fivem.net/api/changelog/versions/linux/server')->throw()->json();
            foreach (['recommended' => 'Recommended', 'latest' => 'Latest', 'optional' => 'Optional', 'critical' => 'Critical'] as $key => $label) {
                $add($channels["{$key}_download"] ?? null, $label, (int) ($channels[$key] ?? 0));
            }

            // The download page has more builds in its page data. It is a website, not an API, so it may change: then only the four above show.
            try {
                $html = Http::timeout(15)->get('https://docs.fivem.net/docs/server-download/', ['platform' => 'legacy', 'os' => 'linux'])->throw()->body();
                foreach (self::pageBuilds($html) as $url => $number) {
                    $add($url, null, $number);
                }
            } catch (Throwable) {
            }

            krsort($builds);

            return array_values($builds);
        });
    }

    /** @return array<string, int> Linux build addresses in the download page's data => build number, 0 when it is not given */
    public static function pageBuilds(string $html): array
    {
        if (!preg_match('~<script id="__NEXT_DATA__"[^>]*>(.*?)</script>~s', $html, $match)) {
            return [];
        }

        $legacy = json_decode($match[1], true)['props']['pageProps']['legacy'] ?? [];
        $urls = [];
        foreach (is_array($legacy) ? $legacy : [] as $channel) {
            foreach ((array) ($channel['linux'] ?? []) as $file) {
                if (is_array($file) && ($url = self::buildUrl((string) ($file['downloadURL'] ?? '')))) {
                    $urls[$url] = preg_match('/(\d{1,7})/', (string) ($file['subtitle'] ?? ''), $number) ? (int) $number[1] : self::buildNumber($url);
                }
            }
        }

        return $urls;
    }

    /**
     * Downloads and unpacks the build in a new hidden folder, then swaps its alpine folder in. The old one is
     * deleted only after the new one is in place; resources, server.cfg and txData are not touched.
     */
    public function install(Server $server, string $url): void
    {
        $url = self::buildUrl($url) ?? throw new InvalidArgumentException('That is not a FiveM Linux build from Cfx.re.');
        $folder = trim((string) config('dutc-games.fivem.folder', 'alpine'), '/');
        if (!Games::safePath($folder)) {
            throw new RuntimeException('The FiveM folder in the panel\'s settings is not a valid path.');
        }
        Games::requireStopped($server);

        $daemon = Games::daemon($server);
        $temp = '.dutc-fivem-' . Str::lower(Str::random(10));
        $daemon->createDirectory($temp, '/');

        try {
            $daemon->pull($url, "/$temp", ['filename' => 'fx.tar.xz', 'foreground' => true]);
            $daemon->decompressFile("/$temp", 'fx.tar.xz');

            if (!Games::isFolder($daemon, "$temp/alpine")) {
                throw new RuntimeException('The download did not contain an alpine folder, so nothing was changed.');
            }

            $old = "$temp-old";
            $hadOld = Games::isFolder($daemon, $folder);
            if ($hadOld) {
                $daemon->renameFiles('/', [['from' => $folder, 'to' => $old]]);
            }

            try {
                $daemon->renameFiles('/', [['from' => "$temp/alpine", 'to' => $folder]]);
            } catch (Throwable $exception) {
                if ($hadOld) {
                    $daemon->renameFiles('/', [['from' => $old, 'to' => $folder]]);
                }

                throw $exception;
            }

            if ($hadOld) {
                $daemon->deleteFiles('/', [$old]);
            }
        } finally {
            $daemon->deleteFiles('/', [$temp]);
        }
    }
}
