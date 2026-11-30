<?php

namespace WindingDuke77\DutcNetwork\Subdomains;

use App\Models\Server;
use Boy132\Subdomains\Enums\RecordType;
use Boy132\Subdomains\Enums\SRVServiceType;
use Boy132\Subdomains\Models\CloudflareDomain;
use Boy132\Subdomains\Models\Subdomain;
use Boy132\Subdomains\Providers\SubdomainsPluginProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use WindingDuke77\DutcNetwork\Models\SubdomainRule;
use RuntimeException;

/**
 * The DNS records a subdomain gets, decided per egg (Admin, Subdomain Records) instead of
 * a record type the user picks. The Subdomains plugin makes the main record; this makes the second one:
 *   A   play.example.com                  -> server IP     (the plugin's)
 *   SRV _minecraft._tcp.play.example.com  -> play.example.com:port   (ours)
 * Our records carry COMMENT (or a comment listed in dutc-network.legacy_record_comments, for records an earlier
 * version made), so only those are ever changed or removed.
 */
final class PairedRecords
{
    public const COMMENT = 'Paired record for a Pelican subdomain (DUTC Network)';

    /**
     * The official Subdomains plugin is installed and enabled. Pelican autoloads every plugin on disk, even disabled
     * or uninstalled ones, so its classes existing says nothing; its provider is only loaded while it is enabled.
     */
    public static function subdomainsEnabled(): bool
    {
        return app()->providerIsLoaded(SubdomainsPluginProvider::class);
    }

    /** @return list<string> every comment that marks one of our records, the current one first */
    public static function comments(): array
    {
        return array_values(array_unique([self::COMMENT, ...(array) config('dutc-network.legacy_record_comments', [])]));
    }

    /**
     * What a rule means. $eggService is the SRV service the egg's features name, used by "auto".
     *
     * @return array{main: 'address'|'cname', srv: ?string} srv is a service such as _minecraft._tcp, or null for none
     */
    public static function planFor(string $rule, ?string $eggService): array
    {
        return match (true) {
            $rule === 'address' => ['main' => 'address', 'srv' => null],
            $rule === 'cname' => ['main' => 'cname', 'srv' => null],
            str_starts_with($rule, 'srv:') && strlen($rule) > 4 => ['main' => 'address', 'srv' => substr($rule, 4)],
            default => ['main' => 'address', 'srv' => $eggService],
        };
    }

    /** @return array{main: 'address'|'cname', srv: ?SRVServiceType} */
    public function plan(Server $server): array
    {
        $rule = class_exists(SubdomainRule::class) && Schema::hasTable('dutc_subdomain_rules')
            ? (SubdomainRule::query()->where('egg_id', $server->egg_id)->value('records') ?? SubdomainRule::AUTO)
            : 'auto';
        $plan = self::planFor($rule, SRVServiceType::fromServer($server)?->value);

        return ['main' => $plan['main'], 'srv' => $plan['srv'] ? SRVServiceType::tryFrom($plan['srv']) : null];
    }

    /** The record type the plugin should make for this server: A or AAAA by its address, or CNAME. */
    public function mainType(Server $server, ?CloudflareDomain $domain = null): RecordType
    {
        if ($this->plan($server)['main'] === 'cname') {
            return RecordType::CNAME;
        }

        $record = self::addressRecord('x', $this->address($server));
        $preferred = $record && $record['type'] === 'AAAA' ? RecordType::AAAA : RecordType::A;

        // As the plugin's own form did: when the address record cannot be used here (the domain allows other types
        // only, or the node's alias is a host name), take the first type that can. None at all: the plugin's error says why.
        $available = $domain?->availableRecordTypes($server) ?? collect();

        return $available->isEmpty() || $available->contains($preferred) ? $preferred : $available->first();
    }

    /** Creates or updates the paired record. Returns a reason when it could not be made, or null. */
    public function sync(Subdomain $subdomain): ?string
    {
        $subdomain->loadMissing(['domain', 'server.allocation', 'server.node', 'server.egg']);
        $server = $subdomain->server;
        $allocation = $server->allocation;
        $service = $this->plan($server)['srv'];
        $base = $this->base($subdomain, $subdomain->name);

        $record = match ($subdomain->record_type) {
            // The plugin made the address record; add the SRV that points at it with the port.
            RecordType::A, RecordType::AAAA => $service && $allocation ? [
                'type' => 'SRV',
                'name' => "{$service->value}.$base",
                'data' => ['priority' => 0, 'weight' => 0, 'port' => $allocation->port, 'target' => $base],
            ] : null,
            // Subdomains made as SRV before the egg rules: add the address record for clients that skip SRV.
            RecordType::SRV => $allocation ? self::addressRecord($base, $this->address($server)) : null,
            default => null,
        };

        // Nothing to pair, or the admin limited this domain to record types that leave this one out.
        $allowed = $subdomain->domain->allowed_record_types;
        if (!$record || ($allowed?->isNotEmpty() && !$allowed->contains(RecordType::from($record['type'])))) {
            return null;
        }

        $zone = $subdomain->domain->cloudflare_id;
        $existing = $this->list($zone, ['name' => $record['name'], 'type' => $record['type']]);
        $others = array_filter($existing, fn (array $r) => !in_array($r['comment'] ?? null, self::comments(), true));
        if ($others) {
            return "There is already a {$record['type']} record for {$record['name']}, so it was left as it is.";
        }

        $payload = $record + ['comment' => self::COMMENT, 'ttl' => 1, 'proxied' => false];
        $mine = array_values($existing);
        $response = $mine
            ? Http::cloudflare()->patch("zones/$zone/dns_records/{$mine[0]['id']}", $payload)->json()
            : Http::cloudflare()->post("zones/$zone/dns_records", $payload)->json();
        $this->check($response);

        return null;
    }

    /** Removes every paired record of this subdomain (any type, any SRV service), under $name when just renamed. */
    public function remove(Subdomain $subdomain, ?string $name = null): void
    {
        $subdomain->loadMissing('domain');
        $zone = $subdomain->domain->cloudflare_id;
        $base = $this->base($subdomain, $name ?? $subdomain->name);

        // Cloudflare filters by comment and name ending; the check below also stops "xplay" matching "play".
        foreach (self::comments() as $comment) {
            foreach ($this->list($zone, ['comment.exact' => $comment, 'name.endswith' => $base, 'per_page' => 100]) as $record) {
                $recordName = strtolower($record['name'] ?? '');
                if (($record['comment'] ?? null) === $comment && ($recordName === $base || str_ends_with($recordName, ".$base"))) {
                    $this->check(Http::cloudflare()->delete("zones/$zone/dns_records/{$record['id']}")->json());
                }
            }
        }
    }

    /** The A or AAAA record for an address, or null for one DNS cannot point at. */
    public static function addressRecord(string $name, ?string $ip): ?array
    {
        return match (true) {
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $ip !== '0.0.0.0' => ['type' => 'A', 'name' => $name, 'content' => $ip],
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && $ip !== '::' => ['type' => 'AAAA', 'name' => $name, 'content' => $ip],
            default => null,
        };
    }

    /** The address the plugin points records at: the allocation's IP, or its alias when the node says so. */
    private function address(Server $server): ?string
    {
        $allocation = $server->allocation;

        return $allocation ? ($server->node->subdomain_use_alias ? $allocation->ip_alias : $allocation->ip) : null;
    }

    private function base(Subdomain $subdomain, string $name): string
    {
        // Cloudflare keeps names in lower case; the plugin lets users type capitals.
        return strtolower($name . '.' . $subdomain->domain->nameWithPrefix());
    }

    /** @return array<int, array<string, mixed>> */
    private function list(string $zone, array $query): array
    {
        $response = Http::cloudflare()->get("zones/$zone/dns_records", $query)->json();
        $this->check($response);

        return $response['result'] ?? [];
    }

    private function check(?array $response): void
    {
        if (!($response['success'] ?? false)) {
            throw new RuntimeException($response['errors'][0]['message'] ?? 'Cloudflare did not answer.');
        }
    }
}
