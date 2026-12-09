<?php

namespace WindingDuke77\DutcNetwork\Subdomains;

use App\Models\Egg;
use App\Models\Server;
use WindingDuke77\DutcNetwork\Models\DnsDomain;
use WindingDuke77\DutcNetwork\Models\GameSubdomain;
use WindingDuke77\DutcNetwork\Models\SubdomainRule;
use WindingDuke77\DutcNetwork\Services\Cloudflare;

/**
 * The DNS records a game subdomain gets, decided per egg (Admin, Subdomain Records) so users only type a name. Each
 * egg has a list of record templates, from a preset or written by the admin ("custom"), for example:
 *   A   {$subdomain}                  -> {$host_ip}
 *   SRV _minecraft._tcp.{$subdomain}  -> 0 0 {$port} {$subdomain}
 * Every name ends in the subdomain and every record carries COMMENT, so a subdomain's records are found, changed and
 * removed without touching anything else in the zone.
 */
final class Records
{
    public const COMMENT = 'Game subdomain (DUTC Network)';

    /** Comments earlier versions gave the records they made, still recognised as ours. */
    private const OLD_COMMENTS = ['Paired record for a Pelican subdomain (DUTC Network)'];

    public const TYPES = ['A', 'AAAA', 'CNAME', 'SRV', 'TXT'];

    /** Egg feature => [SRV service, game]. Eggs name these features for the official Subdomains plugin too. */
    public const SERVICES = [
        'srv-minecraft' => ['_minecraft._tcp', 'Minecraft'],
        'srv-mumble' => ['_mumble._tcp', 'Mumble'],
        'srv-factorio' => ['_factorio._udp', 'Factorio'],
        'srv-rust' => ['_rust._udp', 'Rust'],
        'srv-scpsl' => ['_scpsl._udp', 'SCP: Secret Laboratory'],
        'srv-teamspeak' => ['_ts3._udp', 'TeamSpeak'],
    ];

    /** What the placeholders stand for. {$port_2}, {$port_3}... and {$env.NAME} (a startup variable) work too. */
    public const PLACEHOLDERS = [
        'subdomain' => 'the full name, for example play.example.com',
        'name' => 'the part the user typed, for example play',
        'domain' => 'the domain it is under, for example example.com',
        'host_ip' => 'the server\'s public address: its IP, or what its alias or the node\'s address resolves to when the IP is 0.0.0.0 or private',
        'ip' => 'the primary allocation\'s IP',
        'ip_alias' => 'the primary allocation\'s alias',
        'port' => 'the primary port',
        'node_fqdn' => 'the node\'s address',
    ];

    /** @return list<string> every comment that marks one of our records, the current one first */
    public static function comments(): array
    {
        return array_values(array_unique([self::COMMENT, ...self::OLD_COMMENTS, ...(array) config('dutc-network.legacy_record_comments', [])]));
    }

    /** The SRV service the egg's features name, such as _minecraft._tcp, or null. */
    public static function serviceFor(?Egg $egg): ?string
    {
        foreach (self::SERVICES as $feature => [$service]) {
            if (in_array($feature, $egg?->features ?? [], true)) {
                return $service;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> the templates a preset stands for */
    public static function presetTemplates(string $rule, ?string $eggService): array
    {
        $srv = match (true) {
            $rule === 'address', $rule === 'cname' => null,
            str_starts_with($rule, 'srv:') && strlen($rule) > 4 => substr($rule, 4),
            default => $eggService,
        };

        $templates = [$rule === 'cname'
            ? ['type' => 'CNAME', 'name' => '{$subdomain}', 'content' => '{$node_fqdn}']
            : ['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$host_ip}']];

        if ($srv) {
            $templates[] = ['type' => 'SRV', 'name' => $srv . '.{$subdomain}', 'priority' => 0, 'weight' => 0, 'port' => '{$port}', 'target' => '{$subdomain}'];
        }

        return $templates;
    }

    /** @return list<string> what is wrong with a list of templates, empty when it can be saved */
    public static function templateErrors(array $templates): array
    {
        $errors = $templates ? [] : ['Add at least one record.'];
        $seen = [];

        foreach (array_values($templates) as $i => $template) {
            $n = $i + 1;
            $template = (array) $template;
            $type = strtoupper((string) ($template['type'] ?? ''));
            $name = trim((string) ($template['name'] ?? ''));

            if (!in_array($type, self::TYPES, true)) {
                $errors[] = "Record $n: pick a type.";

                continue;
            }
            if ($name !== '{$subdomain}' && !str_ends_with($name, '.{$subdomain}')) {
                $errors[] = "Record $n: the name must be " . '{$subdomain} or end in .{$subdomain}, so the record goes when the subdomain does.';
            }
            if ($type === 'SRV' && !preg_match('/^_[a-z0-9-]+\._(tcp|udp|tls)\./i', $name)) {
                $errors[] = "Record $n: an SRV name starts with the service and protocol, for example " . '_minecraft._tcp.{$subdomain}.';
            }
            if ($type === 'SRV' && (trim((string) ($template['port'] ?? '')) === '' || trim((string) ($template['target'] ?? '')) === '')) {
                $errors[] = "Record $n: an SRV record needs a port and a target.";
            }
            if ($type !== 'SRV' && trim((string) ($template['content'] ?? '')) === '') {
                $errors[] = "Record $n: it needs content.";
            }
            if (isset($seen["$type $name"])) {
                $errors[] = "Record $n: there is already a $type record named $name.";
            }
            $seen["$type $name"] = true;

            foreach ($template as $value) {
                preg_match_all('/\{\$([^}]*)\}/', (string) (is_scalar($value) ? $value : ''), $found);
                foreach ($found[1] as $placeholder) {
                    // subdomain_target: the Subdomains plugin's node setting, kept working as the node's address.
                    if (!array_key_exists($placeholder, self::PLACEHOLDERS) && $placeholder !== 'subdomain_target'
                        && !preg_match('/^(port_\d+|env\.[A-Za-z0-9_]+)$/', $placeholder)) {
                        $errors[] = "Record $n: " . '{$' . $placeholder . '} is not a placeholder this knows.';
                    }
                }
            }
        }

        return array_values(array_unique($errors));
    }

    /** Fills in the placeholders; one this server has no value for stays as it is (see build). */
    public static function render(string $template, array $vars): string
    {
        return preg_replace_callback('/\{\$([A-Za-z0-9_.]+)\}/', fn (array $m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $template);
    }

    /**
     * A record for Cloudflare from a template, or why it was left out.
     *
     * @return array<string, mixed>|string
     */
    public static function build(array $template, array $vars): array|string
    {
        $type = strtoupper((string) ($template['type'] ?? ''));
        $name = strtolower(self::render((string) ($template['name'] ?? ''), $vars));
        $fields = $type === 'SRV'
            ? ['port' => self::render((string) ($template['port'] ?? ''), $vars), 'target' => strtolower(self::render((string) ($template['target'] ?? ''), $vars))]
            : ['content' => self::render((string) ($template['content'] ?? ''), $vars)];

        foreach ([$name, ...array_values($fields)] as $value) {
            if (preg_match('/\{\$[^}]*\}/', $value, $m)) {
                return "The $type record $name was left out: this server has no value for $m[0].";
            }
        }

        if ($type === 'SRV') {
            $port = $fields['port'];
            if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535 || $fields['target'] === '') {
                return "The SRV record $name was left out: \"$port\" is not a port, or it has no target.";
            }

            return ['type' => 'SRV', 'name' => $name, 'data' => [
                'priority' => (int) ($template['priority'] ?? 0),
                'weight' => (int) ($template['weight'] ?? 0),
                'port' => (int) $port,
                'target' => $fields['target'],
            ]];
        }

        $content = $fields['content'];
        $valid = match ($type) {
            'A' => filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $content !== '0.0.0.0',
            'AAAA' => filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && $content !== '::',
            'CNAME' => (bool) preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z0-9-]+\.?$/i', $content),
            'TXT' => $content !== '',
            default => false,
        };

        return $valid
            ? ['type' => $type, 'name' => $name, 'content' => $type === 'CNAME' ? strtolower($content) : $content]
            : "The $type record $name was left out: \"$content\" is not a valid value for it.";
    }

    /**
     * The address players reach: the first public IP among the candidates, else the first usable one, else null.
     * Host names are looked up (IPv4).
     *
     * @param  list<?string>  $candidates
     */
    public static function pickAddress(array $candidates, ?callable $resolve = null): ?string
    {
        $resolve ??= fn (string $host): ?string => ($ip = gethostbyname($host)) !== $host ? $ip : null;
        $usable = fn (?string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) && !in_array($ip, ['0.0.0.0', '::'], true);

        // Stops at the first public IP, so names after it are never looked up (the admin table asks once per row).
        $ips = [];
        foreach (array_filter($candidates, fn ($c) => filled($c)) as $candidate) {
            $ip = filter_var($candidate, FILTER_VALIDATE_IP) ? $candidate : $resolve(rtrim($candidate, '.'));
            if ($usable($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
            if ($usable($ip)) {
                $ips[] = $ip;
            }
        }

        return $ips[0] ?? null;
    }

    /** @return list<array<string, mixed>> the egg's templates: its own when custom, else its preset's */
    public function templates(Server $server): array
    {
        $row = SubdomainRule::query()->where('egg_id', $server->egg_id)->first();
        $templates = array_values((array) ($row?->templates ?? []));

        // Custom with nothing saved acts as automatic.
        return $row?->records === SubdomainRule::CUSTOM && $templates
            ? $templates
            : self::presetTemplates($row?->records === SubdomainRule::CUSTOM ? SubdomainRule::AUTO : ($row?->records ?? SubdomainRule::AUTO), self::serviceFor($server->egg));
    }

    /** With an SRV record players need no port (the server's address is shown without one). */
    public function hasSrv(Server $server): bool
    {
        return collect($this->templates($server))->contains(fn (array $template) => strtoupper((string) ($template['type'] ?? '')) === 'SRV');
    }

    /** Makes the subdomain's records match its egg's: creates, updates and removes ours. Returns what was left out, or null. */
    public function sync(GameSubdomain $subdomain): ?string
    {
        $subdomain->loadMissing(['domain', 'server.allocation', 'server.allocations', 'server.node', 'server.egg', 'server.variables']);
        if (!$subdomain->server->allocation) {
            return 'This server has no port yet, so its records were not made.';
        }

        $cf = app(Cloudflare::class);
        $zone = $subdomain->domain->zone_id;
        $vars = $this->vars($subdomain);
        $notes = [];
        $wanted = [];
        foreach ($this->templates($subdomain->server) as $template) {
            $record = self::build($template, $vars);
            if (is_string($record)) {
                $notes[] = $record;
            } else {
                $wanted["{$record['type']} {$record['name']}"] = $record;
            }
        }

        // Ours that the egg no longer asks for (or duplicates) go.
        $ours = [];
        foreach ($this->ours($zone, $vars['subdomain']) as $record) {
            $key = strtoupper($record['type']) . ' ' . strtolower($record['name']);
            if (isset($wanted[$key]) && !isset($ours[$key])) {
                $ours[$key] = $record;
            } else {
                $cf->delete($zone, $record['id']);
            }
        }

        foreach ($wanted as $key => $record) {
            $payload = $record + ['comment' => self::COMMENT, 'ttl' => 1, 'proxied' => false];
            if (isset($ours[$key])) {
                $cf->update($zone, $ours[$key]['id'], $payload);
            } elseif ($cf->records($zone, ['name' => $record['name'], 'type' => $record['type']])) {
                $notes[] = "There is already a {$record['type']} record for {$record['name']}, so it was left as it is.";
            } else {
                $cf->create($zone, $payload);
            }
        }

        return $notes ? implode(' ', $notes) : null;
    }

    /** Removes every record of this subdomain, under $name when it was just renamed. */
    public function remove(GameSubdomain $subdomain, ?string $name = null): void
    {
        $subdomain->loadMissing('domain');
        $zone = $subdomain->domain->zone_id;
        $base = strtolower(($name ?? $subdomain->name) . '.' . $subdomain->domain->name);
        foreach ($this->ours($zone, $base) as $record) {
            app(Cloudflare::class)->delete($zone, $record['id']);
        }
    }

    /** Whether something other than our records already uses this name, so a new subdomain would clash. */
    public function taken(GameSubdomain $subdomain): bool
    {
        $subdomain->loadMissing('domain');
        if (self::clashes($subdomain->address(), DnsDomain::query()->pluck('name')->all())) {
            return true;
        }
        $records = app(Cloudflare::class)->records($subdomain->domain->zone_id, ['name' => $subdomain->address()]);

        return collect($records)->contains(fn (array $r) => !in_array($r['comment'] ?? null, self::comments(), true));
    }

    /**
     * Whether a subdomain's full name is one of the panel's domains or a parent of one: taking mc.example.com when
     * mc.example.com is a domain too would put its records over the other domain's subdomains.
     *
     * @param  list<string>  $domains
     */
    public static function clashes(string $address, array $domains): bool
    {
        $address = strtolower($address);

        return collect($domains)->contains(fn (string $domain) => ($domain = strtolower($domain)) === $address || str_ends_with($domain, ".$address"));
    }

    /**
     * Whether a record name is this subdomain's: the name itself or any name under it (its SRV records, names an egg
     * used to ask for), unless it is at or under another subdomain or domain of the panel that sits under this one
     * (play.mc.example.com is not mc.example.com's when play.mc.example.com or mc.example.com belongs to someone else).
     *
     * @param  list<string>  $others  every other subdomain's address and every domain of the panel
     */
    public static function isOwnName(string $name, string $base, array $others = []): bool
    {
        [$name, $base] = [strtolower($name), strtolower($base)];
        $under = fn (string $name, string $parent): bool => $name === $parent || str_ends_with($name, ".$parent");

        return $under($name, $base) && !collect($others)->contains(
            fn (string $other) => ($other = strtolower($other)) !== $base && str_ends_with($other, ".$base") && $under($name, $other)
        );
    }

    /** @return array<string, string> what each placeholder stands for, for this subdomain */
    public function vars(GameSubdomain $subdomain): array
    {
        $server = $subdomain->server;
        $allocation = $server->allocation;
        $vars = [
            'subdomain' => $subdomain->address(),
            'name' => strtolower($subdomain->name),
            'domain' => strtolower($subdomain->domain->name),
            'host_ip' => (string) self::hostIp($server),
            'ip' => (string) $allocation?->ip,
            'ip_alias' => (string) $allocation?->ip_alias,
            'port' => (string) $allocation?->port,
            'node_fqdn' => (string) $server->node->fqdn,
            'subdomain_target' => (string) $server->node->fqdn,
        ];

        // The server's other ports by number: port_2 is the lowest after the primary one.
        foreach ($server->allocations->where('id', '!=', $allocation?->id)->sortBy('port')->values() as $i => $other) {
            $vars['port_' . ($i + 2)] = (string) $other->port;
        }
        foreach ($server->variables as $variable) {
            $vars['env.' . $variable->env_variable] = (string) ($variable->server_value ?? $variable->default_value);
        }

        return $vars;
    }

    public static function hostIp(Server $server): ?string
    {
        $allocation = $server->allocation;

        return $allocation ? self::pickAddress([$allocation->ip, $allocation->ip_alias, $server->node->fqdn]) : null;
    }

    /** @return list<array<string, mixed>> our records that are this subdomain's own (see isOwnName) */
    private function ours(string $zone, string $base): array
    {
        $others = GameSubdomain::query()->with('domain')->get()->map(fn (GameSubdomain $s) => $s->address())
            ->merge(DnsDomain::query()->pluck('name'))->all();
        $found = [];
        foreach (self::comments() as $comment) {
            // Cloudflare filters by comment and name ending; isOwnName then leaves out other subdomains' and domains'.
            foreach (app(Cloudflare::class)->records($zone, ['comment.exact' => $comment, 'name.endswith' => $base]) as $record) {
                if (($record['comment'] ?? null) === $comment && self::isOwnName((string) ($record['name'] ?? ''), $base, $others)) {
                    $found[$record['id']] = $record;
                }
            }
        }

        return array_values($found);
    }
}
