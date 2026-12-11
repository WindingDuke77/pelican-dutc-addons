<?php

namespace WindingDuke77\DutcFiles\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** File history: what a file held before the editor saved over it. */
class FileVersion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'dutc_file_versions';

    protected $fillable = ['server_id', 'user_id', 'path', 'content', 'size'];

    protected $casts = [
        'size' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
