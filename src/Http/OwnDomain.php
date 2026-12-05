<?php

namespace WindingDuke77\DutcStatus\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use WindingDuke77\DutcStatus\Models\Page;

/**
 * On a status page's own domain every address belongs to that page: status.example.com/ is /status, and nothing else of
 * the panel (its sign-in page, its API) can be reached through that name. The panel's own name is never touched.
 */
class OwnDomain
{
    public const CACHE = 'dutc-status.domains';

    /** Request attribute: the part of the path the domain stands for. */
    public const STANDS_FOR = 'dutc-status.stands-for';

    /** Set by the web server's site for status domains (the helper's, or the lines on the Domain tab). */
    public const SITE = 'DUTC_STATUS_SITE';

    public static function panelHost(): string
    {
        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    /** @return array<string, string> domain => the page's short name */
    private static function domains(): array
    {
        try {
            return cache()->remember(self::CACHE, 300, fn () => Page::onOwnDomain()->pluck('slug', 'verified_domain')->all());
        } catch (Throwable) {
            // Before the update's database step, or without a database: the main page's domain as 1.0.0 kept it.
            return ($domain = (string) config('dutc-status.domain')) !== '' ? [$domain => 'main'] : [];
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $panel = $host === self::panelHost();
        $slug = $panel ? null : self::domains()[$host] ?? null;
        if ($slug === null) {
            // A status site whose name no longer has a page (changed, turned off, or still kept by the web server for a
            // while): never the panel's sign-in page under a name somebody else controls.
            return !$panel && $request->server->get(self::SITE) ? app(StatusController::class)->nothing() : $next($request);
        }

        $path = $slug === 'main' ? '/status' : "/status/$slug";
        $request = $request->duplicate(server: ['REQUEST_URI' => rtrim($path . $request->getRequestUri(), '/')] + $request->server->all());
        $request->attributes->set(self::STANDS_FOR, $path);

        return $next($request);
    }
}
