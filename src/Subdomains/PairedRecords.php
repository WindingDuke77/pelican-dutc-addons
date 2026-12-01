<?php

namespace WindingDuke77\DutcNetwork\Subdomains;

use App\Models\Server;
use Boy132\Subdomains\Enums\RecordType;
use Boy132\Subdomains\Enums\SRVServiceType;
use Boy132\Subdomains\Models\CloudflareDomain;
use Boy132\Subdomains\Models\Subdomain;
use Boy132\Subdomains\Providers\SubdomainsPluginProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use WindingDuke77\DutcNetwork\Models\SubdomainRule;
use RuntimeException;

/**
 * The DNS records a subdomain gets, decided per egg (Admin, Subdomain Records) instead of a record type the user
 * picks. Each egg has a list of record templates, either from a preset or written by the admin ("custom"):
 *   A   {$subdomain}                  -> {$host_ip}                      (made by the Subdomains plugin)
 *   SRV _minecraft._tcp.{$subdomain}  -> 0 0 {$port} {$subdomain}         (made here)
 * The record named {$subdomain} of type A, AAAA or CNAME is the plugin's own; every other one is made here and carries
 * COMMENT (or a comment listed in dutc-network.legacy_record_comments, for records an earlier version made), so only
 * those are ever changed or removed. Every name ends in the subdomain, so removing them finds them all.
 */
final class PairedRecords
{
    public const COMMENT = 'Paired record for a Pelican subdomain (DUTC Network)';

    public const TYPES = ['A', 'AAAA', 'CNAME', 'SRV', 'TXT'];

    /** What the placeholders stand for. {$port_2}, {$port_3}... and {$env.NAME} (a startup variable) work too. */
    public const PLACEHOLDERS = [
        'subdomain' => 'the full name, for example play.example.com',
        'name' => 'the part the user typed, for example play',
        'domain' => 'the domain it is under, for example example.com',
        'host_ip' => 'the address the plugin uses: the IP, or the alias when the node uses aliases for subdomains',
        'ip' => 'the primary allocation\'s IP',
        'ip_alias' => 'the primary allocation\'s alias',
        'port' => 'the primary port',
        'node_fqdn' => 'the node\'s address',
        'subdomain_target' => 'the node\'s subdomain target (set in the Subdomains plugin)',
    ];

    /**
     * The official Subdomains plugin is installed and enabled. Pelican autoloads every plugin on disk, even disabled
     * or uninstalled ones, so its classes existing says nothing; its provider is only loaded while it is enabled.
     */
    public static function subdomainsEnabled(): bool
    {
        return app()->providerIsLoaded(SubdomainsPluginProvider::class);
    }

    /** @return list<string> every comment that marks one of our records, the current one first */
    public static function comments(): array
    {
        return array_values(array_unique([self::COMMENT, ...(array) config('dutc-network.legacy_record_comments', [])]));
    }

    /**
     * What a preset means. $eggService is the SRV service the egg's features name, used by "auto".
     *
     * @return array{main: 'address'|'cname', srv: ?string} srv is a service such as _minecraft._tcp, or null for none
     */
    public static function planFor(string $rule, ?string $eggService): array
    {
        return match (true) {
            $rule === 'address' => ['main' => 'address', 'srv' => null],
            $rule === 'cname' => ['main' => 'cname', 'srv' => null],
            str_starts_with($rule, 'srv:') && strlen($rule) > 4 => ['main' => 'address', 'srv' => substr($rule, 4)],
            default => ['main' => 'address', 'srv' => $eggService],
        };
    }

    /** @return list<array<string, mixed>> the templates a preset stands for, the same records it always made */
    public static function presetTemplates(string $rule, ?string $eggService): array
    {
        $plan = self::planFor($rule, $eggService);
        $templates = [$plan['main'] === 'cname'
            ? ['type' => 'CNAME', 'name' => '{$subdomain}', 'content' => '{$subdomain_target}']
            : ['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$host_ip}']];

        if ($plan['srv']) {
            $templates[] = ['type' => 'SRV', 'name' => $plan['srv'] . '.{$subdomain}', 'priority' => 0, 'weight' => 0, 'port' => '{$port}', 'target' => '{$subdomain}'];
        }

        return $templates;
    }

    /** The plugin's own record among the templates: the A, AAAA or CNAME named {$subdomain}. */
    public static function main(array $templates): ?array
    {
        foreach ($templates as $template) {
            if (self::isMain($template)) {
                return $template;
            }
        }

        return null;
    }

    private static function isMain(array $template): bool
    {
        return trim((string) ($template['name'] ?? '')) === '{$subdomain}' && in_array(strtoupper((string) ($template['type'] ?? '')), ['A', 'AAAA', 'CNAME'], true);
    }

    /** @return list<string> what is wrong with a list of templates, empty when it can be saved */
    public static function templateErrors(array $templates): array
    {
        $errors = [];
        if (count(array_filter($templates, fn ($template) => is_array($template) && self::isMain($template))) !== 1) {
            $errors[] = 'Exactly one A, AAAA or CNAME record must be named {$subdomain}: it is the one the Subdomains plugin makes.';
        }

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
                    if (!array_key_exists($placeholder, self::PLACEHOLDERS) && !preg_match('/^(port_\d+|env\.[A-Za-z0-9_]+)$/', $placeholder)) {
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

    /** @return list<array<string, mixed>> the egg's templates: its own when custom, else its preset's */
    public function templates(Server $server): array
    {
        $rule = $this->rule($server);

        return $rule['records'] === SubdomainRule::CUSTOM
            ? $rule['templates']
            : self::presetTemplates($rule['records'], SRVServiceType::fromServer($server)?->value);
    }

    /** With an SRV record players need no port (the server's address is shown without one). */
    public function hasSrv(Server $server): bool
    {
        return collect($this->templates($server))->contains(fn (array $template) => strtoupper((string) ($template['type'] ?? '')) === 'SRV');
    }

    /** The record type the plugin should make for this server: the custom main record's, A or AAAA by its address, or CNAME. */
    public function mainType(Server $server, ?CloudflareDomain $domain = null): RecordType
    {
        $rule = $this->rule($server);
        $main = self::main($this->templates($server));

        if ($rule['records'] === SubdomainRule::CUSTOM && $main) {
            return RecordType::from(strtoupper($main['type']));
        }
        if (strtoupper((string) ($main['type'] ?? '')) === 'CNAME') {
            return RecordType::CNAME;
        }

        $record = self::addressRecord('x', $this->address($server));
        $preferred = $record && $record['type'] === 'AAAA' ? RecordType::AAAA : RecordType::A;

        // As the plugin's own form did: when the address record cannot be used here (the domain allows other types
        // only, or the node's alias is a host name), take the first type that can. None at all: the plugin's error says why.
        $available = $domain?->availableRecordTypes($server) ?? collect();

        return $available->isEmpty() || $available->contains($preferred) ? $preferred : $available->first();
    }

    /** Creates or updates the egg's records beside the plugin's. Returns what could not be made, or null. */
    public function sync(Subdomain $subdomain): ?string
    {
        $subdomain->loadMissing(['domain', 'server.allocation', 'server.allocations', 'server.node', 'server.egg']);
        $server = $subdomain->server;
        if (!$server->allocation) {
            return null;
        }

        $vars = $this->vars($subdomain);

        // Subdomains made as SRV before the egg rules: add the address record for clients that skip SRV.
        if ($subdomain->record_type === RecordType::SRV) {
            $record = self::addressRecord($vars['subdomain'], $vars['host_ip']);

            return $record ? $this->upsert($subdomain, $record) : null;
        }

        $templates = $this->templates($server);
        $main = self::main($templates);
        $notes = [];

        if ($main && $this->rule($server)['records'] === SubdomainRule::CUSTOM) {
            $notes[] = $this->pointMain($subdomain, self::build($main, $vars), $vars);
        }

        foreach ($templates as $template) {
            if ($template !== $main) {
                $record = self::build($template, $vars);
                $notes[] = is_string($record) ? $record : $this->upsert($subdomain, $record);
            }
        }

        $notes = array_values(array_filter($notes));

        return $notes ? implode(' ', $notes) : null;
    }

    /** Removes every paired record of this subdomain (any type, any SRV service), under $name when just renamed. */
    public function remove(Subdomain $subdomain, ?string $name = null): void
    {
        $subdomain->loadMissing('domain');
        $zone = $subdomain->domain->cloudflare_id;
        $base = $this->base($subdomain, $name ?? $subdomain->name);

        // Cloudflare filters by comment and name ending; the check below also stops "xplay" matching "play".
        foreach (self::comments() as $comment) {
            foreach ($this->list($zone, ['comment.exact' => $comment, 'name.endswith' => $base, 'per_page' => 100]) as $record) {
                $recordName = strtolower($record['name'] ?? '');
                if (($record['comment'] ?? null) === $comment && ($recordName === $base || str_ends_with($recordName, ".$base"))) {
                    $this->check(Http::cloudflare()->delete("zones/$zone/dns_records/{$record['id']}")->json());
                }
            }
        }
    }

    /** The A or AAAA record for an address, or null for one DNS cannot point at. */
    public static function addressRecord(string $name, ?string $ip): ?array
    {
        return match (true) {
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $ip !== '0.0.0.0' => ['type' => 'A', 'name' => $name, 'content' => $ip],
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && $ip !== '::' => ['type' => 'AAAA', 'name' => $name, 'content' => $ip],
            default => null,
        };
    }

    /** @return array<string, string> what each placeholder stands for, for this subdomain */
    public function vars(Subdomain $subdomain): array
    {
        $server = $subdomain->server;
        $allocation = $server->allocation;
        $vars = [
            'subdomain' => $this->base($subdomain, $subdomain->name),
            'name' => strtolower($subdomain->name),
            'domain' => strtolower($subdomain->domain->nameWithPrefix()),
            'host_ip' => (string) $this->address($server),
            'ip' => (string) $allocation?->ip,
            'ip_alias' => (string) $allocation?->ip_alias,
            'port' => (string) $allocation?->port,
            'node_fqdn' => (string) $server->node->fqdn,
            'subdomain_target' => (string) $server->node->subdomain_target, // @phpstan-ignore property.notFound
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

    /** @return array{records: string, templates: list<array<string, mixed>>} the egg's rule; custom with nothing saved acts as auto */
    private function rule(Server $server): array
    {
        $row = Schema::hasTable('dutc_subdomain_rules') ? SubdomainRule::query()->where('egg_id', $server->egg_id)->first() : null;
        $records = $row?->records ?? SubdomainRule::AUTO;
        $templates = array_values((array) ($row?->templates ?? []));

        return $records === SubdomainRule::CUSTOM && !$templates
            ? ['records' => SubdomainRule::AUTO, 'templates' => []]
            : ['records' => $records, 'templates' => $templates];
    }

    /** The plugin wrote its record with the server's address (or the node's target); a custom one may point elsewhere. */
    private function pointMain(Subdomain $subdomain, array|string $record, array $vars): ?string
    {
        if (is_string($record) || !$subdomain->cloudflare_id) {
            return is_string($record) ? $record : null;
        }

        $written = $record['type'] === 'CNAME' ? $vars['subdomain_target'] : $vars['host_ip'];
        if (strcasecmp($record['content'], $written) === 0) {
            return null;
        }

        $zone = $subdomain->domain->cloudflare_id;
        $this->check(Http::cloudflare()->patch("zones/$zone/dns_records/$subdomain->cloudflare_id", ['content' => $record['content']])->json());

        return null;
    }

    /** Creates or updates one of our records. Returns why it was left alone, or null. */
    private function upsert(Subdomain $subdomain, array $record): ?string
    {
        // The admin limited this domain to some of the plugin's record types, and this is one it left out.
        $allowed = $subdomain->domain->allowed_record_types;
        $known = RecordType::tryFrom($record['type']);
        if ($known && $allowed?->isNotEmpty() && !$allowed->contains($known)) {
            return null;
        }

        $zone = $subdomain->domain->cloudflare_id;
        $existing = $this->list($zone, ['name' => $record['name'], 'type' => $record['type']]);
        $others = array_filter($existing, fn (array $r) => !in_array($r['comment'] ?? null, self::comments(), true));
        if ($others) {
            return "There is already a {$record['type']} record for {$record['name']}, so it was left as it is.";
        }

        $payload = $record + ['comment' => self::COMMENT, 'ttl' => 1, 'proxied' => false];
        $mine = array_values($existing);
        $response = $mine
            ? Http::cloudflare()->patch("zones/$zone/dns_records/{$mine[0]['id']}", $payload)->json()
            : Http::cloudflare()->post("zones/$zone/dns_records", $payload)->json();
        $this->check($response);

        return null;
    }

    /** The address the plugin points records at: the allocation's IP, or its alias when the node says so. */
    private function address(Server $server): ?string
    {
        $allocation = $server->allocation;

        return $allocation ? ($server->node->subdomain_use_alias ? $allocation->ip_alias : $allocation->ip) : null; // @phpstan-ignore property.notFound
    }

    private function base(Subdomain $subdomain, string $name): string
    {
        // Cloudflare keeps names in lower case; the plugin lets users type capitals.
        return strtolower($name . '.' . $subdomain->domain->nameWithPrefix());
    }

    /** @return array<int, array<string, mixed>> */
    private function list(string $zone, array $query): array
    {
        $response = Http::cloudflare()->get("zones/$zone/dns_records", $query)->json();
        $this->check($response);

        return $response['result'] ?? [];
    }

    private function check(?array $response): void
    {
        if (!($response['success'] ?? false)) {
            throw new RuntimeException($response['errors'][0]['message'] ?? 'Cloudflare did not answer.');
        }
    }
}
