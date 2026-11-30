<?php

namespace WindingDuke77\DutcNetwork\Models;

use App\Models\Allocation;
use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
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
 * @property-read Gateway $gateway
 * @property-read Server $server
 */
class CustomDomain extends Model
{
    protected $table = 'dutc_network_domains';

    protected $fillable = ['domain', 'gateway_id', 'server_id', 'port'];

    protected function casts(): array
    {
        return ['server_id' => 'integer', 'gateway_id' => 'integer', 'port' => 'integer', 'dns_ok' => 'boolean', 'dns_checked_at' => 'datetime'];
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

    /** Whether the domain resolves to (one of) the gateway's addresses; saved for the status column and the push. */
    public function checkDns(): bool
    {
        $ok = (bool) array_intersect(self::resolve($this->domain), self::resolve($this->gateway->address));
        $this->forceFill(['dns_ok' => $ok, 'dns_checked_at' => now()])->saveQuietly();

        return $ok;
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
