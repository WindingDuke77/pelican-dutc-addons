<?php

namespace WindingDuke77\DutcAdmin\Models;

use App\Models\Egg;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The last check of an egg against its source. changes is null when nothing changed; remote_hash is null when the
 * source could not be fetched or read.
 */
class EggUpdate extends Model
{
    protected $table = 'dutc_admin_egg_updates';

    protected $primaryKey = 'egg_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['egg_id', 'checked_at', 'changes', 'remote_hash'];

    protected $casts = ['checked_at' => 'datetime', 'changes' => 'array'];

    public function egg(): BelongsTo
    {
        return $this->belongsTo(Egg::class, 'egg_id');
    }

    /** Eggs to tell admins about: an update, or a check that failed. */
    public function scopeNotice(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereNotNull('changes')->orWhereNull('remote_hash'));
    }

    public function status(): string
    {
        return match (true) {
            $this->remote_hash === null => 'Could not check',
            // Not $this->changes: inside the model that is Eloquent's own list of changed attributes.
            $this->getAttribute('changes') !== null => 'Update available',
            default => 'Up to date',
        };
    }
}
