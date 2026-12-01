<?php

namespace WindingDuke77\DutcNetwork\Subdomains;

use App\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcNetwork\Models\DnsDomain;
use WindingDuke77\DutcNetwork\Models\GameSubdomain;
use WindingDuke77\DutcNetwork\Services\Cloudflare;

/** Adding, removing and moving game subdomains; the records themselves are in Records. */
class GameSubdomains
{
    /** How many subdomains this server's users may add: its own limit (Admin, Subdomains, Limits) or the default. */
    public static function limit(Server $server): int
    {
        $own = DB::table('dutc_subdomain_limits')->where('server_id', $server->id)->value('limit');

        return (int) ($own ?? config('dutc-network.subdomain_limit', 0));
    }

    /** A name the user may take: lower case letters, digits and hyphens, not reserved. Returns why not, or null. */
    public static function nameError(string $name): ?string
    {
        if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $name)) {
            return 'Use letters, digits and hyphens only, up to 63, not starting or ending with a hyphen.';
        }

        return in_array($name, (array) config('dutc-network.reserved_names', []), true) ? 'That name is reserved.' : null;
    }

    /**
     * Adds a subdomain and makes its records. Throws with a message for the user when it cannot.
     *
     * @return array{0: GameSubdomain, 1: ?string} the subdomain, and what was left out
     */
    public function create(Server $server, DnsDomain $domain, string $name): array
    {
        $name = strtolower(trim($name));
        if ($error = self::nameError($name)) {
            throw new RuntimeException($error);
        }
        if (GameSubdomain::query()->where('domain_id', $domain->id)->where('name', $name)->exists()) {
            throw new RuntimeException("$name.{$domain->name} is already taken.");
        }

        $subdomain = new GameSubdomain(['server_id' => $server->id, 'domain_id' => $domain->id, 'name' => $name]);
        $subdomain->setRelation('domain', $domain);
        if (app(Records::class)->taken($subdomain)) {
            throw new RuntimeException("{$subdomain->address()} is already used in DNS.");
        }

        $subdomain->save();
        try {
            $note = app(Records::class)->sync($subdomain);
        } catch (Throwable $exception) {
            $this->delete($subdomain, quietly: true);

            throw $exception;
        }

        return [$subdomain, $note];
    }

    /** Removes the subdomain and its records. Quietly: a record Cloudflare will not remove is reported, not raised. */
    public function delete(GameSubdomain $subdomain, bool $quietly = false): void
    {
        try {
            app(Records::class)->remove($subdomain);
        } catch (Throwable $exception) {
            if (!$quietly) {
                throw $exception;
            }
            report($exception);
        }

        DB::table('dutc_primary_subdomains')->where('subdomain_id', $subdomain->id)->delete();
        $subdomain->delete();
    }

    /** Writes every subdomain of these servers again, after a port, address or egg change. Never throws. */
    public function resync(array $serverIds): void
    {
        if (!Cloudflare::configured()) {
            return;
        }

        foreach (GameSubdomain::query()->whereIn('server_id', array_filter($serverIds))->get() as $subdomain) {
            try {
                app(Records::class)->sync($subdomain);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /** Subdomains the official Subdomains plugin still has, which "Move from the Subdomains plugin" would take over. */
    public static function inPlugin(): int
    {
        return Schema::hasTable('subdomains') && Schema::hasTable('cloudflare_domains') ? DB::table('subdomains')->count() : 0;
    }

    /**
     * Takes over the Subdomains plugin's domains, subdomains and limits. Its records are relabelled as ours and
     * written again for the egg; its rows are then removed without its events, so it never deletes the records.
     *
     * @return list<string> what happened, one line each
     */
    public function moveFromPlugin(): array
    {
        $cf = app(Cloudflare::class);
        $lines = [];

        // Nothing changes unless Cloudflare answers for every domain first (a token limited to another IP does not).
        $zones = [];
        foreach (DB::table('cloudflare_domains')->get() as $old) {
            $name = strtolower(filled($old->prefix ?? '') ? "{$old->prefix}.{$old->name}" : $old->name);
            $zone = (string) ($old->cloudflare_id ?: $cf->zoneFor($name));
            $cf->records($zone, ['name' => $name]);
            $zones[$old->id] = [$name, $zone];
        }

        $domains = [];
        foreach ($zones as $id => [$name, $zone]) {
            $domains[$id] = DnsDomain::query()->firstOrCreate(['name' => $name], ['zone_id' => $zone]);
        }

        if (Schema::hasColumn('servers', 'subdomain_limit')) {
            foreach (DB::table('servers')->whereNotNull('subdomain_limit')->get(['id', 'subdomain_limit']) as $server) {
                DB::table('dutc_subdomain_limits')->updateOrInsert(['server_id' => $server->id], ['limit' => (int) $server->subdomain_limit, 'created_at' => now(), 'updated_at' => now()]);
            }
            $lines[] = 'Each server\'s subdomain limit was copied.';
        }

        // Primary choices by the plugin's ids, read before any changes so a new id never matches an old one.
        $primaries = DB::table('dutc_primary_subdomains')->get()->keyBy('subdomain_id');

        foreach (DB::table('subdomains')->orderBy('id')->get() as $old) {
            $domain = $domains[$old->domain_id] ?? null;
            $name = strtolower((string) $old->name);
            if (!$domain || !Server::query()->whereKey($old->server_id)->exists()) {
                $lines[] = "Skipped $name: its domain or server is gone.";

                continue;
            }

            $subdomain = GameSubdomain::query()->firstOrCreate(['domain_id' => $domain->id, 'name' => $name], ['server_id' => $old->server_id]);
            if ($old->cloudflare_id ?? null) {
                try {
                    $cf->update($domain->zone_id, $old->cloudflare_id, ['comment' => Records::COMMENT]);
                } catch (Throwable $exception) {
                    // Gone from Cloudflare already: sync makes it again.
                    report($exception);
                }
            }

            if ($primary = $primaries->get($old->id)) {
                DB::table('dutc_primary_subdomains')->where('id', $primary->id)->update(['subdomain_id' => $subdomain->id]);
            }
            DB::table('subdomains')->where('id', $old->id)->delete();

            try {
                $note = app(Records::class)->sync($subdomain);
                $lines[] = "Moved {$subdomain->address()}." . ($note ? " $note" : '');
            } catch (Throwable $exception) {
                report($exception);
                $lines[] = "Moved {$subdomain->address()}, but its records were not updated: {$exception->getMessage()}";
            }
        }

        return $lines;
    }
}
