<?php

namespace WindingDuke77\DutcNetwork\Models;

use App\Models\Allocation;
use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use WindingDuke77\DutcNetwork\Services\Ports;

/**
 * A server owner's domain, served by a gateway and forwarded to one of the server's ports. The port, not the
 * allocation, is kept, so the domain follows the server to a new node or IP when the port stays the same.
 *
 * @property int $id
 * @property string $domain
 * @property int $gateway_id
 * @property int $server_id
 * @property int $port
 * @property bool $dns_ok
 * @property Carbon|null $dns_checked_at
 * @property string|null $token
 * @property Carbon|null $verified_at
 * @property-read Gateway $gateway
 * @property-read Server $server
 */
class CustomDomain extends Model
{
    protected $table = 'dutc_network_domains';

    /** The TXT record that proves the domain is the owner's goes at this name in front of it. */
    public const TXT = '_dutc-domain';

    protected $fillable = ['domain', 'gateway_id', 'server_id', 'port'];

    protected static function booted(): void
    {
        static::creating(fn (self $domain) => $domain->token ??= Str::random(32));
    }

    protected function casts(): array
    {
        return ['server_id' => 'integer', 'gateway_id' => 'integer', 'port' => 'integer', 'dns_ok' => 'boolean', 'dns_checked_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(Gateway::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * Lower case without a trailing dot, or null unless it is a full hostname: two or more labels of letters, digits
     * and inner hyphens, 63 characters each, 253 in all, ending in a name that starts with a letter (so not an IP).
     * International names are entered in their xn-- form.
     */
    public static function normalise(?string $domain): ?string
    {
        $domain = strtolower(trim((string) $domain));
        $domain = str_ends_with($domain, '.') ? substr($domain, 0, -1) : $domain;
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

        return strlen($domain) <= 253 && preg_match("/^(?:$label\\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D", $domain) ? $domain : null;
    }

    /** The server's allocation on this port (the primary one first), or null when the server no longer has it. */
    public function targetAllocation(): ?Allocation
    {
        return $this->server?->allocations
            ->sortByDesc(fn (Allocation $allocation) => $allocation->id === $this->server->allocation_id)
            ->firstWhere('port', $this->port);
    }

    /**
     * Whether the domain resolves to (one of) the gateway's addresses and is proven the owner's; saved for the status
     * column and the push. The TXT record is needed once, so nobody can take a name they do not control, such as
     * one still pointing at the gateway after its server was deleted.
     */
    public function checkDns(): bool
    {
        $verified = $this->verified_at !== null || self::proves(self::texts(self::TXT . ".$this->domain"), (string) $this->token);
        $ok = $verified && array_intersect(self::resolve($this->domain), self::resolve($this->gateway->address));
        $this->forceFill(['dns_ok' => $ok, 'dns_checked_at' => now(), 'verified_at' => $this->verified_at ?? ($verified ? now() : null)])->saveQuietly();

        return $ok;
    }

    /** @param  list<string>  $texts  the TXT values at _dutc-domain.<domain> */
    public static function proves(array $texts, string $token): bool
    {
        return $token !== '' && collect($texts)->contains(fn (string $text) => hash_equals($token, trim($text)));
    }

    /** @return list<string> the TXT values at a name; PHP joins a long value's parts */
    private static function texts(string $host): array
    {
        return array_map(fn (array $record): string => (string) ($record['txt'] ?? ''), @dns_get_record($host, DNS_TXT) ?: []);
    }

    /** @return string[] */
    private static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [inet_ntop(inet_pton($host))];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        // A CNAME's own entry has no address; the addresses it leads to follow it in the answer.
        return array_values(array_filter(array_map(fn (array $record) => isset($record['ip']) || isset($record['ipv6'])
            ? inet_ntop(inet_pton($record['ip'] ?? $record['ipv6']))
            : null, $records)));
    }

    /** host:port the gateway dials for this domain, or null when the server no longer has the port. */
    public function upstream(): ?string
    {
        $allocation = $this->targetAllocation();

        return $allocation ? Ports::ofAllocation($allocation) : null;
    }
}
