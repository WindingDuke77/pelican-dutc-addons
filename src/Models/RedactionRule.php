<?php

namespace WindingDuke77\DutcAdmin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Text matching the pattern is replaced before an audit log entry is saved. */
class RedactionRule extends Model
{
    protected $table = 'dutc_redaction_rules';

    protected $fillable = ['name', 'pattern', 'replacement', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];

    /** Added once on install or update. Admins can edit, turn off or delete them. */
    public const BASIC = [
        ['name' => 'Login and register commands', 'pattern' => '(?i)^/?(?:login|l|register|reg|changepassword|changepw|cp|auth)\s+\K.+', 'replacement' => '[redacted]', 'enabled' => true],
        ['name' => 'Game server password commands', 'pattern' => '(?i)\b(?:rcon_password|sv_password|rcon\.password|server\.password|sv_setsteamaccount|enablecheats)\s+\K(?:"[^"]*"|\S+)', 'replacement' => '[redacted]', 'enabled' => true],
        ['name' => 'Password, token and key settings', 'pattern' => '(?i)\b(?:password|passwd|pwd|pass|secret|token|access_token|api[_-]?key|apikey)\s*[=:]\s*["\']?\K[^\s&#"\',;]+', 'replacement' => '[redacted]', 'enabled' => true],
        ['name' => 'Passwords in links', 'pattern' => '(://[^/\s:@]+):[^/\s@]+@', 'replacement' => '$1:[redacted]@', 'enabled' => true],
        ['name' => 'Discord webhook tokens', 'pattern' => '(discord(?:app)?\.com/api/webhooks/\d+/)[\w-]+', 'replacement' => '$1[redacted]', 'enabled' => true],
        ['name' => 'API tokens (GitHub, GitLab, Discord bots, CurseForge and others)', 'pattern' => '\b(?:gh[pousr]_[A-Za-z0-9]{36,}|github_pat_\w{22,}|glpat-[\w-]{20,}|sk-[\w-]{20,}|xox[abprs]-[\w-]{10,}|[MNO][\w-]{23,25}\.[\w-]{6}\.[\w-]{27,})\b|\$2[aby]\$\d\d\$[./A-Za-z0-9]{53}', 'replacement' => '[redacted]', 'enabled' => true],
        ['name' => 'Email addresses', 'pattern' => '[\w.+-]+@[\w-]+(?:\.[\w-]+)+', 'replacement' => '[email]', 'enabled' => false],
        ['name' => 'IP addresses', 'pattern' => '\b\d{1,3}(?:\.\d{1,3}){3}\b', 'replacement' => '[ip]', 'enabled' => false],
    ];

    /** Adds every basic rule whose name is not taken yet; returns how many were added. */
    public static function addBasic(): int
    {
        $have = static::query()->pluck('name')->all();
        $added = 0;

        foreach (static::BASIC as $rule) {
            if (!in_array($rule['name'], $have, true)) {
                DB::table('dutc_redaction_rules')->insert($rule + ['created_at' => now(), 'updated_at' => now()]);
                $added++;
            }
        }

        cache()->forget('dutc-admin.redaction-rules');

        return $added;
    }

    /** Startup variables named like secrets (RCON_PASSWORD, STEAM_TOKEN, API_KEY) never keep their values in the log. */
    public static function hideSecretVariable(?string $event, array $properties): array
    {
        if ($event === 'server:startup.edit' && preg_match('/PASS|TOKEN|SECRET|KEY|AUTH|GSLT|LICEN[CS]E/i', (string) ($properties['variable'] ?? ''))) {
            foreach (['old', 'new'] as $key) {
                // An empty value stays empty, so the log still shows when a secret was first set or cleared.
                if (($properties[$key] ?? '') !== '') {
                    $properties[$key] = '[redacted]';
                }
            }
        }

        return $properties;
    }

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
