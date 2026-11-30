<?php

namespace WindingDuke77\DutcAdmin\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One finished migrator import, for the list on the Migrator page. */
class Import extends Model
{
    protected $table = 'dutc_admin_imports';

    protected $fillable = ['user_id', 'source', 'counts'];

    protected $casts = ['counts' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
