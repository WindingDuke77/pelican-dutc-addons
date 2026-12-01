<?php

namespace WindingDuke77\DutcNetwork\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The DNS records a subdomain gets for servers of one egg, set in Admin, Subdomain Records and used by
 * DUTC Network's game subdomains. `records` is one of: auto, address, cname, srv:<service> (for example srv:_minecraft._tcp,
 * which means an A record plus that SRV record), or custom, which uses `templates` (see SubdomainsRecords::templateErrors).
 */
class SubdomainRule extends Model
{
    public const AUTO = 'auto';

    public const CUSTOM = 'custom';

    protected $table = 'dutc_subdomain_rules';

    protected $fillable = ['egg_id', 'records', 'templates'];

    protected function casts(): array
    {
        return ['templates' => 'array'];
    }
}
