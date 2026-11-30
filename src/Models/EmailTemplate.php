<?php

namespace WindingDuke77\DutcPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** An admin's own wording for one of the panel's emails, in one language. */
class EmailTemplate extends Model
{
    protected $table = 'dutc_panel_email_templates';

    protected $fillable = ['notification', 'locale', 'subject', 'body', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => cache()->forget('dutc-panel.templates'));
        static::deleted(fn () => cache()->forget('dutc-panel.templates'));
    }

    /** The enabled template for this email in the user's language, else in the panel's default language. */
    public static function for(string $notification, ?string $locale): ?self
    {
        $templates = cache()->rememberForever('dutc-panel.templates', fn () => Schema::hasTable('dutc_panel_email_templates')
            ? static::query()->where('enabled', true)->get()->keyBy(fn (self $t) => $t->notification . '|' . $t->locale)
            : collect());

        return $templates->get($notification . '|' . $locale) ?? $templates->get($notification . '|' . config('app.locale', 'en'));
    }
}
