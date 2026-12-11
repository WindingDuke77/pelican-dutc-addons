<?php

namespace WindingDuke77\DutcPanel\Models;

use Illuminate\Database\Eloquent\Model;

/** When a user's 2FA grace period started, and the last reminder sent to them: 7 or 1 days before the end. */
class TwoFactorGrace extends Model
{
    protected $table = 'dutc_panel_2fa_grace';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['user_id', 'starts_at', 'reminded'];

    protected $casts = ['starts_at' => 'datetime', 'reminded' => 'integer'];
}
