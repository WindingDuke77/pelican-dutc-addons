<?php

namespace WindingDuke77\DutcStatus;

use App\Models\Node;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;
use WindingDuke77\DutcStatus\Http\OwnDomain;
use WindingDuke77\DutcStatus\Models\Page;

/**
 * A page's own domain: the records to add, and whether they work yet. Nothing is looked up until someone asks.
 *
 * The main page's domain is set by an admin and trusted as it is. A person's is served only once its DNS proves it:
 * it points at the panel, and a TXT record holds the page's code. So nobody can take a name they do not control.
 */
final class Domains
{
    /** The TXT record's name goes in front of the domain. */
    public const TXT = '_dutc-status';

    /** What the helper in resources/host says about each domain, as people see it. */
    public const HOST = [
        'ready' => 'The certificate is ready.',
        'waiting' => 'The panel gets a certificate for it within a few minutes.',
        'dns' => 'The panel waits until the name points at it.',
        'failed' => 'Getting a certificate failed. The panel tries again later by itself.',
        'taken' => 'The web server has another site with this name. Ask the panel\'s admin.',
        'nginx' => 'The web server did not take the change. Ask the panel\'s admin.',
    ];

    private const DOH = 'https://cloudflare-dns.com/dns-query';

    /**
     * Lower case without a trailing dot, or null unless it is a full hostname (as DUTC Network's CustomDomain::normalise).
     * International names are entered in their xn-- form.
     */
    public static function normalise(?string $domain): ?string
    {
        $domain = strtolower(trim((string) $domain));
        $domain = str_ends_with($domain, '.') ? substr($domain, 0, -1) : $domain;
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

        return strlen($domain) <= 253 && preg_match("/^(?:$label\\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D", $domain) ? $domain : null;
    }

    /** Why a name cannot be a page's domain, or null if it can. */
    public static function refused(string $domain): ?string
    {
        return match (true) {
            in_array($domain, [OwnDomain::panelHost(), self::target()], true) => 'That is the panel\'s own address.',
            Node::query()->where('fqdn', $domain)->exists() => 'That name belongs to one of the panel\'s machines.',
            Schema::hasTable('dutc_network_gateways') && DB::table('dutc_network_gateways')->where('address', $domain)->exists() => 'That name belongs to one of the panel\'s machines.',
            Schema::hasTable('dutc_network_domains') && DB::table('dutc_network_domains')->where('domain', $domain)->exists() => 'That name is already used by a game server.',
            default => null,
        };
    }

    /** Where domains point: a name in the settings, or the panel's own. */
    public static function target(): string
    {
        return config('dutc-status.target') ?: OwnDomain::panelHost();
    }

    /** @return list<string> the addresses of the target, for the A and AAAA records shown instead of a CNAME */
    public static function targetAddresses(): array
    {
        return cache()->remember('dutc-status.target.' . self::target(), 3600, fn () => self::lookup(self::target())[1]);
    }

    /** The value of the TXT record that proves a person's domain. */
    public static function code(Page $page): string
    {
        return "dutc-status=$page->domain_token";
    }

    /** The answer the page gives at /api/here, which only this panel can work out. */
    public static function proof(Page $page, string $asked): string
    {
        return hash_hmac('sha256', "dutc-status:here:$page->id:$asked", (string) config('app.key'));
    }

    /** @return list<string> the domains the web server should answer for: proven, allowed and switched on */
    public static function served(): array
    {
        return Page::onOwnDomain()->with('user')->get()->filter->served()->pluck('verified_domain')->sort()->values()->all();
    }

    /**
     * Checks the page's domain and keeps the answer: the lights DNS found, Proven yours (people's pages), Certificate
     * ready and Page opens. Each is true, false, or null for not checked. A person's domain is served from the moment
     * it is proven; only the daily check takes it away again.
     *
     * @return array<string, mixed>
     */
    public static function check(Page $page): array
    {
        $domain = (string) $page->domain;
        $state = ['at' => time(), 'dns' => self::points($domain)];
        if (!$page->isMain()) {
            $state['proof'] = self::owned($page);
            if ($state['dns'][0] && $state['proof'][0] && $page->verified_domain !== $domain) {
                $page->forceFill(['verified_domain' => $domain])->saveQuietly();
                $page->forget();
            }
        }

        // Only a proven name is asked, so a person cannot make the panel call an address of their choosing.
        if ($page->verified_domain === $domain) {
            [$state['cert'], $state['opens']] = self::opens($page);
        } else {
            [$state['cert'], $state['opens']] = [[null, 'Not checked until both records are right.'], [false, 'Waits for both records.']];
        }

        // Through Cloudflare's proxy the addresses are Cloudflare's, so a page that opens is the proof.
        if ($state['opens'][0] && !$state['dns'][0]) {
            $state['dns'] = [true, 'Reaches the panel through a proxy.'];
        }
        $page->forceFill(['domain_state' => $state])->saveQuietly();

        return $state;
    }

    /** Once a day: a person's domain that fails three days running stops being served, and the helper lets it go. */
    public static function recheck(): void
    {
        Page::query()->whereNotNull('user_id')->whereNotNull('verified_domain')->each(function (Page $page): void {
            $proof = self::owned($page);
            if ($proof[0] === null) {
                return;
            }
            $misses = $proof[0] && self::points($page->verified_domain)[0] ? 0 : ($page->domain_state['misses'] ?? 0) + 1;
            $page->forceFill(['domain_state' => ['misses' => $misses] + ($page->domain_state ?? [])]);
            if ($misses >= 3) {
                $page->forceFill(['verified_domain' => null, 'domain_state' => null]);
            }
            $page->saveQuietly();
            $page->forget();
        });
    }

    /**
     * What the helper last said, kept by the dutc-status:host command.
     *
     * @return ?array{at: int, domains: array<string, array{state: string, note: string, retry: int}>}
     */
    public static function host(): ?array
    {
        try {
            $value = DB::table('dutc_status_settings')->where('key', 'host')->value('value');
        } catch (Throwable) {
            return null;
        }

        return is_string($value) && is_array($host = json_decode($value, true)) ? $host : null;
    }

    /** Keeps the helper's report. It runs as root, but its words are still only shown, never followed. */
    public static function saveHost(array $report): void
    {
        $domains = collect((array) ($report['domains'] ?? []))->take(500)
            ->filter(fn (mixed $about, mixed $domain): bool => is_string($domain) && self::normalise($domain) === $domain && is_array($about))
            ->map(fn (array $about): array => [
                'state' => array_key_exists($about['state'] ?? '', self::HOST) ? $about['state'] : 'waiting',
                'note' => mb_substr(is_string($about['note'] ?? null) ? $about['note'] : '', 0, 300),
                'retry' => (int) ($about['retry'] ?? 0),
            ]);
        DB::table('dutc_status_settings')->upsert([['key' => 'host', 'value' => json_encode(['at' => time(), 'domains' => $domains])]], ['key'], ['value']);
    }

    /** One line for the settings about the helper. */
    public static function helperNote(): string
    {
        $at = self::host()['at'] ?? null;
        $install = 'sudo bash ' . plugin_path('dutc-status', 'resources', 'host', 'install.sh');

        return match (true) {
            $at === null => "For their certificates with nginx, run once as root: $install. With Caddy, see DOCS.md.",
            time() - $at < 300 => 'The helper on this machine gets their certificates. It last ran ' . now()->createFromTimestamp($at)->diffForHumans() . '.',
            default => 'The helper last ran ' . now()->createFromTimestamp($at)->diffForHumans() . ". If it was removed, run $install again.",
        };
    }

    /** @return array{0: ?bool, 1: string} whether the name leads to the target */
    private static function points(string $domain): array
    {
        $target = self::target();
        [$name, $addresses] = self::lookup($domain);

        return match (true) {
            $name === null && !$addresses => [false, 'No record found yet. A new record can take a few minutes to show, sometimes an hour.'],
            $name === $target || ($addresses && !array_diff($addresses, self::lookup($target)[1])) => [true, "Points at $target."],
            default => [false, 'Points somewhere else: ' . ($name ?? implode(', ', $addresses)) . '.'],
        };
    }

    /** @return array{0: ?bool, 1: string} whether the TXT record proves the name is the page owner's; null when the DNS did not answer */
    private static function owned(Page $page): array
    {
        $domain = (string) $page->domain;
        if ($why = self::refused($domain)) {
            return [false, $why];
        }
        if (Page::query()->where('verified_domain', $domain)->whereKeyNot($page->id)->exists()) {
            return [false, 'Another page already uses this name.'];
        }
        $texts = self::texts(self::TXT . ".$domain");

        return match (true) {
            $texts === null => [null, 'The DNS did not answer. Try again in a minute.'],
            in_array(self::code($page), $texts, true) => [true, 'The TXT record proves it is yours.'],
            $texts === [] => [false, 'No TXT record found yet. A new record can take a few minutes to show.'],
            default => [false, 'The TXT record holds something else. It should be ' . self::code($page) . '.'],
        };
    }

    /** @return array{0: array{0: ?bool, 1: string}, 1: array{0: ?bool, 1: string}} the lights Certificate ready and Page opens */
    private static function opens(Page $page): array
    {
        $asked = bin2hex(random_bytes(16));
        $request = Http::withUserAgent('DUTC-Status')->withoutRedirecting()->connectTimeout(5)->timeout(8);
        if (!$page->isMain()) {
            // A person decides where their name leads. Ask only an address on the internet (or the panel's own), and
            // that very address, so the panel cannot be used to look at its own network.
            $addresses = self::lookup((string) $page->domain)[1];
            $ip = $addresses[0] ?? null;
            if ($ip === null || array_filter($addresses, fn (string $ip): bool => !in_array($ip, self::targetAddresses(), true) && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE))) {
                return [[null, 'Not checked, because the name does not lead to an address on the internet.'], [false, 'The name does not lead to an address on the internet.']];
            }
            $request = $request->withOptions(['curl' => [CURLOPT_RESOLVE => ["$page->domain:443:" . (str_contains($ip, ':') ? "[$ip]" : $ip)]]]);
        }
        try {
            $answer = $request->get("https://$page->domain/api/here", ['n' => $asked]);
        } catch (ConnectionException $e) {
            $tls = (bool) preg_match('/ssl|certificate|tls/i', $e->getMessage());

            return [
                $tls ? [false, 'There is no valid certificate for this name yet.'] : [null, 'Not checked, because nothing answered.'],
                [false, $tls ? 'Waits for the certificate.' : 'Nothing answers at this name on port 443 yet.'],
            ];
        }

        return [
            [true, 'Valid for this name.'],
            hash_equals(self::proof($page, $asked), (string) $answer->json('here'))
                ? [true, 'Opens this page.']
                : [false, $page->isMain() ? 'Something else answers there. Add the name to the web server, as shown below.' : 'Something else answers there.'],
        ];
    }

    /**
     * Asks a public resolver over HTTPS, so the server's own resolver cannot remember an early "no such name".
     *
     * @return array{0: ?string, 1: list<string>} the CNAME, if any, and the addresses the name leads to
     */
    private static function lookup(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [null, [inet_ntop(inet_pton($host))]];
        }

        $a = self::doh($host, 'A');
        $aaaa = self::doh($host, 'AAAA');
        if ($a !== null && $aaaa !== null) {
            $answers = collect([...$a, ...$aaaa]);
            $name = $answers->firstWhere('type', 5)['data'] ?? null;
            $addresses = $answers->whereIn('type', [1, 28])->pluck('data');
        } else {
            $records = collect(@dns_get_record($host, DNS_A | DNS_AAAA) ?: []);
            $name = $records->firstWhere('type', 'CNAME')['target'] ?? null;
            $addresses = $records->map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null);
        }

        return [
            is_string($name) ? strtolower(rtrim($name, '.')) : null,
            $addresses->filter(fn ($ip) => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP))->map(fn (string $ip) => inet_ntop(inet_pton($ip)))->unique()->values()->all(),
        ];
    }

    /** @return ?list<string> the TXT values at a name, or null when no resolver answered */
    private static function texts(string $host): ?array
    {
        $answers = self::doh($host, 'TXT');
        if ($answers === null) {
            $records = @dns_get_record($host, DNS_TXT);

            return $records === false ? null : array_map(fn (array $record): string => (string) ($record['txt'] ?? ''), $records);
        }

        // Long values come in parts: "abc" "def".
        return collect($answers)->where('type', 16)->map(fn (array $answer): string => (string) preg_replace('/"\s*"/', '', trim((string) $answer['data'], '"')))->values()->all();
    }

    /** @return ?list<array{type: int, data: string}> the answers, or null when the resolver did not answer */
    private static function doh(string $name, string $type): ?array
    {
        try {
            $json = Http::accept('application/dns-json')->timeout(5)->get(self::DOH, ['name' => $name, 'type' => $type])->throw()->json();
        } catch (Throwable) {
            return null;
        }

        // 0 is an answer and 3 is "no such name"; anything else means the resolver could not tell.
        return in_array($json['Status'] ?? null, [0, 3], true) ? array_values(array_filter((array) ($json['Answer'] ?? []), 'is_array')) : null;
    }
}
