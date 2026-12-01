<?php

namespace WindingDuke77\DutcNetwork\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A subdomain that points at a game server, such as play.example.com. Its DNS records follow the egg's rule
 * (Admin, Subdomain Records); see Subdomains\Records.
 *
 * @property int $id
 * @property int $server_id
 * @property int $domain_id
 * @property string $name
 * @property Server $server
 * @property DnsDomain $domain
 */
class GameSubdomain extends Model
{
    protected $table = 'dutc_subdomains';

    protected $fillable = ['server_id', 'domain_id', 'name'];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(DnsDomain::class, 'domain_id');
    }

    /** The full name, for example play.example.com. */
    public function address(): string
    {
        return strtolower($this->name . '.' . $this->domain->name);
    }
}
