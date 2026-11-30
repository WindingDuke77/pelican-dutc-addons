<?php

namespace WindingDuke77\DutcServers\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A server split from another, and what it took.
 *
 * @property int $parent_id
 * @property int $child_id
 * @property int $memory
 * @property int $disk
 * @property int $cpu
 * @property int|null $allocation_id
 * @property-read Server|null $child
 */
class Split extends Model
{
    protected $table = 'dutc_servers_splits';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['parent_id' => 'int', 'child_id' => 'int', 'memory' => 'int', 'disk' => 'int', 'cpu' => 'int', 'allocation_id' => 'int'];
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'child_id');
    }
}
