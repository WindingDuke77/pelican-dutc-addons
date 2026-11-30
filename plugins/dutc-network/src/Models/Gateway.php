<?php

namespace WindingDuke77\DutcNetwork\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use WindingDuke77\DutcNetwork\Services\Caddy;

/**
 * A Caddy that serves custom domains from one stable address. The panel owns the "dutc" HTTP server in its config.
 *
 * @property int $id
 * @property string $name
 * @property string $address public hostname or IP that customer DNS points at
 * @property string $admin_url Caddy's admin API as the panel reaches it
 * @property string|null $auth_header "Name: value", stored encrypted
 * @property Carbon|null $pushed_at
 * @property string|null $push_error
 */
class Gateway extends Model
{
    protected $table = 'dutc_network_gateways';

    protected $fillable = ['name', 'address', 'admin_url', 'auth_header'];

    protected $hidden = ['auth_header'];

    protected function casts(): array
    {
        return ['auth_header' => 'encrypted', 'pushed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Domains go with the gateway; their routes are taken off that Caddy while it can still be reached.
        static::deleting(function (self $gateway): void {
            $gateway->domains()->delete();
            app(Caddy::class)->clear($gateway);
        });
    }

    public function domains(): HasMany
    {
        return $this->hasMany(CustomDomain::class);
    }

    /** A hostname, or an IP address other than 0.0.0.0 and ::. */
    public static function validAddress(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP)) {
            return !in_array(inet_ntop(inet_pton($address)), ['0.0.0.0', '::'], true);
        }

        return CustomDomain::normalise($address) === $address;
    }

    /** http or https, with a host, and no user name, password, query or fragment (secrets go in the header). */
    public static function validAdminUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && filled($parts['host'] ?? null)
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['fragment']);
    }

    /** One "Name: value" line; no line breaks, so it cannot add other headers. */
    public static function validHeader(string $header): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9-]+:\h*\S[^\r\n]*$/D', $header);
    }

    /** @return array{type: string, value: string} the record a customer creates for a domain on this address */
    public static function dnsRecord(string $address): array
    {
        return match (true) {
            (bool) filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) => ['type' => 'A', 'value' => $address],
            (bool) filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) => ['type' => 'AAAA', 'value' => $address],
            default => ['type' => 'CNAME', 'value' => $address],
        };
    }
}
