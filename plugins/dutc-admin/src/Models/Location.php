<?php

namespace WindingDuke77\DutcAdmin\Models;

use App\Models\Node;
use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A place nodes are in ("uk", "us-east"), as Pterodactyl had. A node is in at most one location. */
class Location extends Model
{
    protected $table = 'dutc_admin_locations';

    protected $fillable = ['short', 'description'];

    public function nodes(): BelongsToMany
    {
        return $this->belongsToMany(Node::class, 'dutc_admin_location_node', 'location_id', 'node_id');
    }

    public function serverCount(): int
    {
        return Server::query()->whereIn('node_id', $this->nodes()->pluck('nodes.id'))->count();
    }

    /** The location a node is in, if any. */
    public static function ofNode(int $nodeId): ?self
    {
        return static::query()->whereHas('nodes', fn ($query) => $query->where('nodes.id', $nodeId))->first();
    }
}
