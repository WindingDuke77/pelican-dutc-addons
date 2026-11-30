<?php

namespace WindingDuke77\DutcPanel\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One email the panel tried to send. Bodies are not kept: they can hold password links.
 * shortcut: a failed send is only seen as "no delivery confirmation" after a few minutes; hooking the queue's
 * failed jobs would give the reason, worth it if admins ask why.
 */
class Email extends Model
{
    protected $table = 'dutc_panel_emails';

    protected $fillable = ['user_id', 'to', 'subject', 'notification', 'templated', 'status', 'sent_at'];

    protected $casts = ['templated' => 'boolean', 'sent_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** sent, sending (just now) or failed (no confirmation after a few minutes) */
    public function state(): string
    {
        if ($this->status === 'sent') {
            return 'sent';
        }

        return $this->created_at?->lt(now()->subMinutes((int) config('dutc-panel.email_confirm_minutes', 5))) ? 'failed' : 'sending';
    }
}
