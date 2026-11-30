<?php

namespace WindingDuke77\DutcPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Key and value settings for this add-on (custom code, mail layout, single sign-on). */
class Setting extends Model
{
    protected $table = 'dutc_panel_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** @return array<string, string|null> cached until a setting is saved */
    public static function values(): array
    {
        return cache()->rememberForever('dutc-panel.settings', fn (): array => Schema::hasTable('dutc_panel_settings')
            ? static::query()->pluck('value', 'key')->all()
            : []);
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::values()[$key] ?? $default;
    }

    public static function enabled(string $key, bool $default = false): bool
    {
        return filter_var(static::get($key, $default ? '1' : '0'), FILTER_VALIDATE_BOOL);
    }

    /** @param array<string, mixed> $values */
    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            static::query()->updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : $value]);
        }

        cache()->forget('dutc-panel.settings');
    }
}
