<?php

namespace WindingDuke77\DutcAdmin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Text matching the pattern is replaced before an audit log entry is saved. */
class RedactionRule extends Model
{
    protected $table = 'dutc_redaction_rules';

    protected $fillable = ['name', 'pattern', 'replacement', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => cache()->forget('dutc-admin.redaction-rules'));
        static::deleted(fn () => cache()->forget('dutc-admin.redaction-rules'));
    }

    /** The pattern as PHP needs it; admins type it without delimiters. */
    public static function compile(string $pattern): string
    {
        return '~' . str_replace('~', '\~', $pattern) . '~u';
    }

    public static function isValid(string $pattern): bool
    {
        return @preg_match(static::compile($pattern), '') !== false;
    }

    /** Replaces every match of every enabled rule in all strings of $value, however deeply nested. */
    public static function redact(mixed $value): mixed
    {
        $rules = cache()->remember('dutc-admin.redaction-rules', 60, fn () => Schema::hasTable('dutc_redaction_rules')
            ? static::query()->where('enabled', true)->get(['pattern', 'replacement'])->toArray()
            : []);

        return $rules ? static::apply($value, $rules) : $value;
    }

    /** @param array<int, array{pattern: string, replacement: string}> $rules */
    public static function apply(mixed $value, array $rules): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item) => static::apply($item, $rules), $value);
        }

        if (!is_string($value)) {
            return $value;
        }

        foreach ($rules as $rule) {
            $result = @preg_replace(static::compile($rule['pattern']), $rule['replacement'], $value);

            // Text that is not valid UTF-8 (binary pasted into a command) is matched byte by byte instead of hidden whole.
            if ($result === null && preg_last_error() === PREG_BAD_UTF8_ERROR) {
                $result = @preg_replace(substr(static::compile($rule['pattern']), 0, -1), $rule['replacement'], $value);
            }

            // Any other error (for example PCRE's backtrack limit on a long command) must not let the text through.
            $value = $result ?? $rule['replacement'];
        }

        return $value;
    }
}
