<?php

namespace WindingDuke77\DutcAdmin\Services;

use App\Enums\EggFormat;
use App\Models\Egg;
use App\Services\Eggs\Sharing\EggExporterService;
use App\Services\Eggs\Sharing\EggImporterService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use Throwable;
use WindingDuke77\DutcAdmin\Filament\Admin\Pages\EggCatalog;
use WindingDuke77\DutcAdmin\Jobs\CheckEggUpdate;
use WindingDuke77\DutcAdmin\Models\EggUpdate;

/** Compares eggs in use with their source: the egg's update URL, or else the Egg Catalog's version of it. */
final class EggUpdates
{
    /** Queues a check of every egg that a server uses, and forgets eggs no server uses any more. */
    public static function queueAll(): void
    {
        $eggIds = Egg::query()->whereHas('servers')->pluck('id')->all();
        EggUpdate::query()->whereNotIn('egg_id', $eggIds)->delete();

        foreach ($eggIds as $eggId) {
            CheckEggUpdate::dispatch($eggId);
        }
    }

    public static function check(Egg $egg): void
    {
        try {
            $url = self::sourceUrl($egg);
            if ($url === null) {
                // Nothing to compare with, so nothing to say.
                EggUpdate::query()->whereKey($egg->id)->delete();

                return;
            }

            $remote = self::parts(self::parse(self::fetch($url)));
            $local = self::parts(app(EggImporterService::class)->parse(app(EggExporterService::class)->handle($egg->id, EggFormat::JSON), EggFormat::JSON));
            $changes = self::diff($local, $remote);
            $row = ['changes' => $changes ?: null, 'remote_hash' => md5(json_encode($remote, JSON_THROW_ON_ERROR))];
        } catch (Throwable $exception) {
            logger()->warning("DUTC Admin could not check the egg {$egg->name} for updates: {$exception->getMessage()}");
            $row = ['changes' => null, 'remote_hash' => null];
        }

        EggUpdate::query()->updateOrCreate(['egg_id' => $egg->id], $row + ['checked_at' => now()]);
    }

    /** Pelican's own importer, so variables are matched by env name and servers keep their values. */
    public static function update(Egg $egg): void
    {
        $url = self::sourceUrl($egg) ?? throw new RuntimeException('This egg has no source to update from.');
        $raw = self::fetch($url);
        // The egg keeps its own uuid, which its icon and Pelican's own update check go by, and its update URL when
        // the source names none, so the next check uses the same source.
        $raw['uuid'] = $egg->uuid;
        $raw['meta']['update_url'] = ($raw['meta']['update_url'] ?? null) ?: $egg->update_url;

        app(EggImporterService::class)->fromContent(json_encode($raw, JSON_THROW_ON_ERROR), EggFormat::JSON, $egg);
        self::check($egg->refresh());
    }

    /** The egg's own update URL, else the catalogue's egg of the same name, else null. */
    public static function sourceUrl(Egg $egg): ?string
    {
        if (filled($egg->update_url)) {
            return $egg->update_url;
        }

        $catalog = EggCatalog::catalog();
        // The catalogue is never empty when it loads, and an egg must not look up to date because it did not.
        throw_if($catalog->isEmpty(), new RuntimeException('The egg catalogue could not be loaded.'));

        return $catalog->first(fn (array $entry) => mb_strtolower($entry['name']) === mb_strtolower($egg->name))['url'] ?? null;
    }

    /** @return array<string, mixed> the egg file as it is */
    private static function fetch(string $url): array
    {
        $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        $yaml = in_array($extension, ['yaml', 'yml'], true);
        throw_unless($yaml || $extension === 'json', new RuntimeException('The update URL is not a .json or .yaml file.'));

        $body = Http::timeout(10)->connectTimeout(5)->get($url)->throw()->body();
        $raw = $yaml ? Yaml::parse($body) : json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        throw_unless(is_array($raw), new RuntimeException('The source is not an egg file.'));

        return $raw;
    }

    /**
     * Pelican's own reading of an egg file, so both sides get the same upgrades.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private static function parse(array $raw): array
    {
        return app(EggImporterService::class)->parse(json_encode($raw, JSON_THROW_ON_ERROR), EggFormat::JSON);
    }

    /**
     * The parts of a parsed egg that matter to servers, with whitespace made even so only real changes count.
     *
     * @param  array<string, mixed>  $egg
     * @return array{text: array<string, string>, variables: array<string, array{name: string, default: string, rules: string, user_viewable: bool, user_editable: bool}>}
     */
    public static function parts(array $egg): array
    {
        $text = fn (mixed $value): string => is_scalar($value) || $value === null ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : self::json($value);
        $json = function (mixed $value) use ($text): string {
            $decoded = is_string($value) ? json_decode($value, true) : $value;

            return is_array($decoded) ? self::json($decoded) : $text($value);
        };
        $sorted = function (mixed $list) use ($text): string {
            $list = array_map($text, (array) $list);
            ksort($list);

            return self::json($list);
        };

        $variables = [];
        foreach ((array) ($egg['variables'] ?? []) as $variable) {
            $rules = is_array($variable['rules'] ?? null) ? $variable['rules'] : explode('|', (string) ($variable['rules'] ?? ''));
            $variables[strtoupper((string) ($variable['env_variable'] ?? ''))] = [
                'name' => $text($variable['name'] ?? ''),
                'default' => $text($variable['default_value'] ?? ''),
                'rules' => implode('|', array_filter(array_map($text, $rules), fn (string $rule) => $rule !== '')),
                'user_viewable' => (bool) ($variable['user_viewable'] ?? false),
                'user_editable' => (bool) ($variable['user_editable'] ?? false),
            ];
        }
        ksort($variables);

        return [
            'text' => [
                'Startup command' => $sorted($egg['startup_commands'] ?? []),
                'Install script' => $text($egg['scripts']['installation']['script'] ?? ''),
                'Install container' => $text($egg['scripts']['installation']['container'] ?? ''),
                'Install entrypoint' => $text($egg['scripts']['installation']['entrypoint'] ?? ''),
                'Config files' => $json($egg['config']['files'] ?? ''),
                'Startup detection' => $json($egg['config']['startup'] ?? ''),
                'Stop command' => $text($egg['config']['stop'] ?? ''),
                'Docker images' => $sorted($egg['docker_images'] ?? []),
            ],
            'variables' => $variables,
        ];
    }

    /**
     * What the source has that the egg does not. warn marks a new variable that servers must be given a value for.
     *
     * @param  array{text: array<string, string>, variables: array<string, array<string, mixed>>}  $local
     * @param  array{text: array<string, string>, variables: array<string, array<string, mixed>>}  $remote
     * @return list<array{text: string, warn: bool}>
     */
    public static function diff(array $local, array $remote): array
    {
        $changes = [];
        foreach ($remote['text'] as $part => $value) {
            if ($value !== ($local['text'][$part] ?? '')) {
                $changes[] = ['text' => "$part changed", 'warn' => false];
            }
        }

        foreach (array_diff_key($remote['variables'], $local['variables']) as $env => $variable) {
            $name = $variable['name'] !== '' ? " ({$variable['name']})" : '';
            $needsValue = $variable['default'] === '' && in_array('required', explode('|', $variable['rules']), true);
            $changes[] = $needsValue
                ? ['text' => "New variable $env$name. It is required and has no default, so each server needs a value.", 'warn' => true]
                : ['text' => "New variable $env$name", 'warn' => false];
        }

        foreach (array_diff_key($local['variables'], $remote['variables']) as $env => $variable) {
            $changes[] = ['text' => "Removed variable $env. Servers lose their value for it.", 'warn' => false];
        }

        $fields = ['default' => 'default', 'rules' => 'rules', 'user_viewable' => 'users see', 'user_editable' => 'users edit'];
        foreach (array_intersect_key($remote['variables'], $local['variables']) as $env => $variable) {
            $changed = array_keys(array_filter($fields, fn (string $label, string $field) => $variable[$field] !== $local['variables'][$env][$field], ARRAY_FILTER_USE_BOTH));
            if ($changed) {
                $changes[] = ['text' => "Changed variable $env: " . implode(', ', array_map(fn (string $field) => $fields[$field], $changed)), 'warn' => false];
            }
        }

        return $changes;
    }

    /** @param  list<array{text: string, warn: bool}>  $changes */
    public static function changesHtml(array $changes): HtmlString
    {
        $items = array_map(fn (array $change) => '<li' . ($change['warn'] ? ' class="dutc-warn"' : '') . '>' . e($change['text']) . '</li>', $changes);

        return new HtmlString('<ul class="dutc-egg-changes">' . implode('', $items) . '</ul>');
    }

    private static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
