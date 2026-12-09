<?php

namespace WindingDuke77\DutcNetwork\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;
use WindingDuke77\DutcNetwork\Models\CustomDomain;
use WindingDuke77\DutcNetwork\Models\Gateway;

/**
 * Talks to a gateway's Caddy admin API (https://caddyserver.com/docs/api). The panel owns one HTTP server in that
 * config, apps.http.servers.dutc, and replaces it whole on every push; the rest of the Caddy config is left alone.
 */
final class Caddy
{
    public const SERVER = 'dutc';

    /**
     * The HTTP server JSON for these domains. Each gets a host matcher, which is what turns on Caddy's automatic
     * HTTPS (certificates and the redirect from port 80) for that name.
     *
     * @param  array<string, string>  $routes  domain => upstream host:port
     * @return array<string, mixed>
     */
    public static function server(array $routes): array
    {
        ksort($routes);

        return [
            'listen' => [':443'],
            'routes' => array_map(fn (string $domain, string $dial) => [
                'match' => [['host' => [$domain]]],
                'handle' => [['handler' => 'reverse_proxy', 'upstreams' => [['dial' => $dial]]]],
                'terminal' => true,
            ], array_keys($routes), array_values($routes)),
        ];
    }

    /**
     * Sends the gateway its domains: only those proven the owner's whose DNS points at it, so Caddy never asks for
     * certificates it cannot get (Let's Encrypt limits failed attempts). Returns the error, or null; the result is
     * saved on the gateway.
     */
    public function push(Gateway $gateway): ?string
    {
        $routes = [];
        foreach ($gateway->domains()->where('dns_ok', true)->whereNotNull('verified_at')->with('server.allocations.node')->get() as $domain) {
            /** @var CustomDomain $domain */
            if ($dial = $domain->upstream()) {
                $routes[$domain->domain] = $dial;
            }
        }

        $config = self::server($routes);

        try {
            // POST sets or replaces the key but needs its parents; on a Caddy with no HTTP app yet only PUT creates them.
            $response = $this->client($gateway)->post($this->url($gateway), $config);
            if ($response->failed() && str_contains($response->body(), 'invalid traversal path')) {
                $response = $this->client($gateway)->put($this->url($gateway), $config);
            }

            $error = $response->failed()
                ? "Caddy answered {$response->status()}: " . Str::limit(trim((string) ($response->json('error') ?? $response->body())), 500)
                : null;
        } catch (Throwable $exception) {
            $error = 'Could not reach the Caddy admin API: ' . Str::limit($exception->getMessage(), 500);
        }

        $gateway->forceFill(['pushed_at' => now(), 'push_error' => $error])->saveQuietly();

        return $error;
    }

    /** Removes the panel's server from that Caddy, if it can be reached. */
    public function clear(Gateway $gateway): void
    {
        try {
            $this->client($gateway)->delete($this->url($gateway));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** DNS for every domain, then every gateway: catches what model events miss, and domains whose DNS changed. */
    public function resync(): void
    {
        CustomDomain::query()->with('gateway')->each(fn (CustomDomain $domain) => $domain->checkDns());
        Gateway::query()->each(fn (Gateway $gateway) => $this->push($gateway));
    }

    private function url(Gateway $gateway): string
    {
        return rtrim($gateway->admin_url, '/') . '/config/apps/http/servers/' . self::SERVER;
    }

    private function client(Gateway $gateway): PendingRequest
    {
        $request = Http::acceptJson()->asJson()->timeout(5)->connectTimeout(3)->withoutRedirecting();

        if ($gateway->auth_header) {
            [$name, $value] = explode(':', $gateway->auth_header, 2);
            $request->withHeaders([$name => trim($value)]);
        }

        return $request;
    }
}
