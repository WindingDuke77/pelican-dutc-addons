<?php

namespace WindingDuke77\DutcFiles\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file or folder moved to /.dutc-trash/<slot>/<name> instead of being deleted. */
class TrashItem extends Model
{
    protected $table = 'dutc_trash_items';

    protected $fillable = ['server_id', 'user_id', 'original_path', 'slot', 'name', 'is_directory', 'size', 'expires_at'];

    protected $casts = [
        'is_directory' => 'boolean',
        'size' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
