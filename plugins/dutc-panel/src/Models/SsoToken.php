<?php

namespace WindingDuke77\DutcPanel\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-use sign-in link made through the API for a billing system such as WHMCS. Only the hash is stored. */
class SsoToken extends Model
{
    protected $table = 'dutc_panel_sso_tokens';

    protected $fillable = ['user_id', 'token_hash', 'redirect', 'expires_at', 'used_at'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
