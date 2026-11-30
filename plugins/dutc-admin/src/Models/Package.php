<?php

namespace WindingDuke77\DutcAdmin\Models;

use App\Models\Egg;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reusable server configuration: game (egg), image and limits. */
class Package extends Model
{
    protected $table = 'dutc_packages';

    protected $fillable = ['name', 'description', 'egg_id', 'image', 'cpu', 'memory', 'disk', 'database_limit', 'allocation_limit', 'backup_limit', 'node_tags'];

    protected $casts = [
        'node_tags' => 'array',
    ];

    public function egg(): BelongsTo
    {
        return $this->belongsTo(Egg::class);
    }
}
