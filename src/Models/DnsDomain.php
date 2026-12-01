<?php

namespace WindingDuke77\DutcNetwork\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A domain on Cloudflare that game subdomains go under (play.example.com under example.com).
 *
 * @property int $id
 * @property string $name
 * @property string $zone_id
 */
class DnsDomain extends Model
{
    protected $table = 'dutc_dns_domains';

    protected $fillable = ['name', 'zone_id'];

    public function subdomains(): HasMany
    {
        return $this->hasMany(GameSubdomain::class, 'domain_id');
    }
}
