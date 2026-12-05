<?php

namespace WindingDuke77\DutcStatus\Http;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Exception\HttpException;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Domains;
use WindingDuke77\DutcStatus\Logo;
use WindingDuke77\DutcStatus\Models\Page;
use WindingDuke77\DutcStatus\PageData;
use WindingDuke77\DutcStatus\Pin;
use WindingDuke77\DutcStatus\Theme;

class StatusController
{
    public function page(Request $request): Response
    {
        $page = $this->find($request);
        $base = $this->base($request, $page);
        [$logo, $icon] = [Logo::url($page, $base), Logo::url($page, $base, 'icon')];
        $images = implode(' ', array_unique(array_filter(["'self'", Logo::origin($logo), Logo::origin($icon)])));

        $feed = self::shared($page);

        return response(view('dutc-status::page', ['title' => $page->title, 'base' => $base, 'scheme' => Theme::scheme($page), 'colour' => Theme::colour($page->background), 'logo' => $logo, 'icon' => $icon, 'feed' => $feed]))
            ->header('Cache-Control', 'no-cache')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Frame-Options', 'DENY')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; img-src $images; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    }

    public function asset(Request $request): Response
    {
        $file = basename($request->path());

        return $this->text((string) file_get_contents(plugin_path('dutc-status', 'resources', 'assets', $file)), $file === 'app.js' ? 'text/javascript' : 'text/css');
    }

    public function theme(Request $request): Response
    {
        return $this->text(Theme::css($this->find($request)), 'text/css');
    }

    public function image(Request $request): BinaryFileResponse
    {
        $file = Logo::file($this->find($request), basename($request->path())) ?? throw new HttpException(404);

        // A panel logo may be an SVG; opened by itself it may not run anything.
        return response()->file($file['path'], [
            'Content-Type' => $file['type'], 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $page = $this->find($request);
        if (!Access::locked($page)) {
            return $this->json(PageData::for($page) + ['public' => true]);
        }

        $at = Pin::unlockedAt($page, $request->cookie(Pin::cookie($page)));
        if ($at === null) {
            return $this->json(['locked' => true, 'ready' => $page->pin !== null], 401);
        }

        $answer = $this->json(PageData::for($page));

        // Every day a device is used its memory starts again, so the PIN is only typed once.
        return time() - $at > 86400 ? $answer->withCookie($this->cookie($request, $page)) : $answer;
    }

    /** A small picture of the page's state and uptime, to put on a website or in a README. */
    public function badge(Request $request): Response
    {
        $data = $this->shareable($request);
        $items = collect($data['groups'])->flatMap(fn (array $group) => $group['items']);
        $open = collect($data['posts'] ?? [])->filter(fn (array $post) => $post['starts'] <= $data['now'] && !($post['ends'] && $post['ends'] <= $data['now']));
        $uptime = $items->pluck('uptime')->filter(fn ($value) => $value !== null);
        [$word, $colour] = match (true) {
            $items->contains('state', 'down') || $open->contains('kind', 'problem') => ['down', '#c62828'],
            $items->contains('state', 'maintenance') || $open->contains('kind', 'maintenance') => ['maintenance', '#1f6fbf'],
            $items->contains('state', 'up') => ['up', '#1b7f2a'],
            default => ['not known', '#5f5f6f'],
        };
        $right = $uptime->isEmpty() ? $word : sprintf('%s, %s%%', $word, rtrim(rtrim(number_format(min(100, $uptime->avg()), 2, '.', ''), '0'), '.'));
        $left = mb_strimwidth($this->find($request)->title, 0, 32, '...');
        // About 7 pixels a letter, as in the usual badges.
        [$a, $b] = [12 + 7 * mb_strlen($left), 12 + 7 * mb_strlen($right)];
        [$width, $middleA, $middleB] = [$a + $b, $a / 2, $a + $b / 2];
        $e = fn (string $text) => htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        [$both, $left, $right] = [$e("$left: $right"), $e($left), $e($right)];
        $svg = <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" width="$width" height="20" role="img" aria-label="$both"><title>$both</title><rect width="$a" height="20" rx="3" fill="#3c3c4a"/><rect x="$a" width="$b" height="20" rx="3" fill="$colour"/><rect x="$a" width="4" height="20" fill="$colour"/><g fill="#fff" font-family="Verdana,DejaVu Sans,sans-serif" font-size="11" text-anchor="middle"><text x="$middleA" y="14">$left</text><text x="$middleB" y="14">$right</text></g></svg>
            SVG;

        return response($svg)->header('Content-Type', 'image/svg+xml; charset=utf-8')->header('Cache-Control', 'public, max-age=120')
            ->header('X-Content-Type-Options', 'nosniff')->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
    }

    /** RSS: what is written on the page, and the problems of the last 14 days. */
    public function feed(Request $request): Response
    {
        $data = $this->shareable($request);
        $page = $this->find($request);
        $link = $request->getSchemeAndHttpHost() . ($this->base($request, $page) ?: '/');
        $e = fn (?string $text) => htmlspecialchars((string) $text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $kinds = ['notice' => 'Notice', 'problem' => 'Problem', 'maintenance' => 'Maintenance'];
        $entries = collect($data['posts'] ?? [])->map(fn (array $post) => [
            'at' => $post['starts'], 'title' => "{$kinds[$post['kind']]}: {$post['title']}",
            'text' => implode("\n\n", array_filter([$post['body'], ...array_map(fn (array $update) => gmdate('j M H:i', $update['at']) . " UTC: {$update['text']}", $post['updates'])])),
        ])->merge(collect($data['incidents'])->map(fn (array $incident) => [
            'at' => $incident['began'],
            'title' => $incident['ended'] ? "{$incident['label']} was down" : "{$incident['label']} is down",
            'text' => $incident['ended'] ? 'Working again after about ' . max(1, (int) round(($incident['ended'] - $incident['began']) / 60)) . ' minutes.' : 'Still down.',
        ]))->sortByDesc('at')->take(50);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0"><channel>'
            . "<title>{$e($page->title)}</title><link>{$e($link)}</link><description>{$e($page->title)}</description><ttl>5</ttl>";
        foreach ($entries as $entry) {
            $id = sha1("$page->id|{$entry['at']}|{$entry['title']}");
            $xml .= "<item><title>{$e($entry['title'])}</title><link>{$e($link)}</link><guid isPermaLink=\"false\">$id</guid>"
                . '<pubDate>' . gmdate(DATE_RSS, $entry['at']) . "</pubDate><description>{$e($entry['text'])}</description></item>";
        }

        return $this->text($xml . '</channel></rss>', 'application/rss+xml');
    }

    /** Badge and feed are for public pages only, and only while the panel allows them. */
    public static function shared(Page $page): bool
    {
        return config('dutc-status.feeds') && !Access::locked($page);
    }

    private function shareable(Request $request): array
    {
        $page = $this->find($request);
        if (!self::shared($page)) {
            abort($this->nothing());
        }

        return PageData::for($page);
    }

    public function unlock(Request $request): JsonResponse
    {
        // A form on another site cannot send JSON, so it cannot try PINs through a visitor's browser.
        abort_unless($request->isJson(), 400);
        $pin = $request->json('pin');
        abort_unless(is_string($pin) && strlen($pin) <= 12, 400);
        $page = $this->find($request);
        if ($page->pin === null) {
            return $this->json(['error' => 'No PIN has been set yet.'], 503);
        }

        $result = Pin::attempt($page, $pin, (string) $request->ip());

        return match (true) {
            $result === true => $this->json([])->withCookie($this->cookie($request, $page)),
            $result === false => $this->json(['error' => 'That PIN is not right.'], 403),
            default => $this->json(['error' => 'Too many tries.', 'wait' => $result], 429),
        };
    }

    /** Lets the panel see that a domain leads to this page (the "Page opens" light). */
    public function here(Request $request): JsonResponse
    {
        $asked = $request->query('n');
        abort_unless(is_string($asked) && preg_match('/^[a-f0-9]{32}$/D', $asked), 400);

        return $this->json(['here' => Domains::proof($this->find($request), $asked)]);
    }

    /** Caddy asks this before it gets a certificate for a name ("on_demand_tls ask"): yes only for a served page's domain. */
    public function ask(Request $request): Response
    {
        $domain = Domains::normalise(is_string($request->query('domain')) ? $request->query('domain') : null);

        return $this->text('', 'text/plain', $domain !== null && in_array($domain, Domains::served(), true) ? 200 : 404);
    }

    /** A short plain answer: on somebody's own domain the panel's error page would be out of place. */
    public function nothing(): Response
    {
        return $this->text("There is no page here.\n", 'text/plain', 404);
    }

    private function find(Request $request): Page
    {
        $slug = $request->route('slug');
        try {
            $page = $slug === null ? Page::main() : Page::query()->whereNotNull('user_id')->where('slug', $slug)->first();
        } catch (QueryException) {
            // The add-on's files are here, but its database step has not run yet.
            throw new HttpException(503);
        }
        if (!$page?->served()) {
            abort($this->nothing());
        }

        return $page;
    }

    /** What the page's own addresses start with: nothing on its own domain. */
    private function base(Request $request, Page $page): string
    {
        return substr($page->path(), strlen((string) $request->attributes->get(OwnDomain::STANDS_FOR)));
    }

    private function cookie(Request $request, Page $page): Cookie
    {
        return cookie(Pin::cookie($page), Pin::token($page), Pin::DAYS * 1440, '/', null, $request->isSecure(), true, false, 'strict');
    }

    private function text(string $text, string $type, int $status = 200): Response
    {
        return response($text, $status)->header('Content-Type', "$type; charset=utf-8")->header('Cache-Control', 'no-cache')
            ->header('X-Content-Type-Options', 'nosniff')->header('X-Robots-Tag', 'noindex');
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
