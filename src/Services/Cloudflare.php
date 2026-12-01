<?php

namespace WindingDuke77\DutcNetwork\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Cloudflare's DNS API with the token from Admin, Plugins, DUTC Network, Settings. Every failure throws. */
class Cloudflare
{
    private const API = 'https://api.cloudflare.com/client/v4/';

    public static function configured(): bool
    {
        return filled(config('dutc-network.cloudflare_token'));
    }

    /**
     * The zone a domain is in: its own, or the nearest parent's (games.example.com is in example.com).
     *
     * @return string the zone id
     */
    public function zoneFor(string $domain): string
    {
        $labels = explode('.', strtolower(trim($domain, '. ')));
        while (count($labels) >= 2) {
            $zones = $this->get('zones', ['name' => implode('.', $labels)]);
            if ($zones) {
                return (string) $zones[0]['id'];
            }
            array_shift($labels);
        }

        throw new RuntimeException("The Cloudflare token cannot see a zone for $domain. Add the domain to Cloudflare, or give the token Zone Read on it.");
    }

    /** @return array<int, array<string, mixed>> */
    public function records(string $zone, array $query): array
    {
        return $this->get("zones/$zone/dns_records", $query + ['per_page' => 100]);
    }

    public function create(string $zone, array $record): void
    {
        $this->check($this->client()->post("zones/$zone/dns_records", $record)->json());
    }

    public function update(string $zone, string $id, array $record): void
    {
        $this->check($this->client()->patch("zones/$zone/dns_records/$id", $record)->json());
    }

    public function delete(string $zone, string $id): void
    {
        $this->check($this->client()->delete("zones/$zone/dns_records/$id")->json());
    }

    /** @return array<int, array<string, mixed>> */
    private function get(string $path, array $query): array
    {
        $response = $this->client()->get($path, $query)->json();
        $this->check($response);

        return $response['result'] ?? [];
    }

    private function client(): PendingRequest
    {
        if (!self::configured()) {
            throw new RuntimeException('No Cloudflare token yet: add one in Admin, Plugins, DUTC Network, Settings.');
        }

        return Http::acceptJson()->withToken((string) config('dutc-network.cloudflare_token'))
            ->baseUrl(self::API)->connectTimeout(5)->timeout(15);
    }

    private function check(?array $response): void
    {
        if (!($response['success'] ?? false)) {
            throw new RuntimeException('Cloudflare: ' . ($response['errors'][0]['message'] ?? 'no answer'));
        }
    }
}
