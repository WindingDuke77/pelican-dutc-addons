<?php

// Checks for the rules that decide which addresses, paths, log text and branding values get through.
// Runs against a Pelican install's autoloader (for the Laravel and Filament base classes) with this repo's code:
//   php tests/run.php /var/www/pelican      (deploy.sh runs it before every deploy)

use WindingDuke77\DutcAdmin\Models\RedactionRule;
use WindingDuke77\DutcFiles\Filament\Server\Widgets\FolderTree;
use WindingDuke77\DutcFiles\Services\GitImporter;
use WindingDuke77\DutcPanel\Whitelabel;

$panel = rtrim($argv[1] ?? '/var/www/pelican', '/');
$loader = require "$panel/vendor/autoload.php";
foreach (['dutc-theme' => 'DutcTheme', 'dutc-files' => 'DutcFiles', 'dutc-servers' => 'DutcServers', 'dutc-admin' => 'DutcAdmin', 'dutc-panel' => 'DutcPanel', 'dutc-network' => 'DutcNetwork', 'dutc-metrics' => 'DutcMetrics', 'dutc-games' => 'DutcGames', 'dutc-status' => 'DutcStatus'] as $dir => $namespace) {
    $loader->setPsr4("WindingDuke77\\$namespace\\", __DIR__ . "/../plugins/$dir/src/");
}

$failed = 0;
$check = function (string $name, mixed $actual, mixed $expected) use (&$failed): void {
    if ($actual !== $expected) {
        $failed++;
        echo "FAIL $name\n  expected " . var_export($expected, true) . "\n  got      " . var_export($actual, true) . "\n";
    }
};

// Git: only https archives from the three hosts, no credentials, ports, queries or path tricks.
$archive = fn (string $url, string $branch = 'main') => GitImporter::parse($url, $branch)['archive'] ?? null;
$check('github', $archive('https://github.com/pelican-eggs/minecraft'), 'https://codeload.github.com/pelican-eggs/minecraft/zip/refs/heads/main');
$check('github .git and branch path', $archive('https://github.com/a/b.git', 'feature/x'), 'https://codeload.github.com/a/b/zip/refs/heads/feature/x');
$check('github name', GitImporter::parse('https://github.com/a/b.git', 'main')['name'] ?? null, 'b');
$check('gitlab subgroup', $archive('https://gitlab.com/g/sub/p'), 'https://gitlab.com/g/sub/p/-/archive/main/p-main.zip');
$check('codeberg', $archive('https://codeberg.org/a/b', 'dev'), 'https://codeberg.org/a/b/archive/dev.zip');
foreach ([
    'http' => ['http://github.com/a/b', 'main'],
    'other host' => ['https://evil.example/a/b', 'main'],
    'credentials' => ['https://user:pw@github.com/a/b', 'main'],
    'port' => ['https://github.com:8443/a/b', 'main'],
    'query' => ['https://github.com/a/b?x=1', 'main'],
    'dot dot segment' => ['https://github.com/../b', 'main'],
    'github deep path' => ['https://github.com/a/b/c', 'main'],
    'one segment' => ['https://github.com/a', 'main'],
    'branch climbs' => ['https://github.com/a/b', '../x'],
    'branch dot dot' => ['https://github.com/a/b', 'a..b'],
    'branch space' => ['https://github.com/a/b', 'a b'],
] as $name => [$url, $branch]) {
    $check("git refuses $name", GitImporter::parse($url, $branch), null);
}

// Folder tree paths come from the browser.
$clean = (new ReflectionMethod(FolderTree::class, 'clean'))->getClosure((new ReflectionClass(FolderTree::class))->newInstanceWithoutConstructor());
$check('tree keeps plain path', $clean('/world/region/'), 'world/region');
$check('tree root', $clean(''), '');
foreach (['../x', 'a/../b', 'a/./b', "a\0"] as $bad) {
    $check('tree refuses ' . json_encode($bad), $clean($bad), null);
}

// Redaction: every string, however nested, and it fails closed when a pattern errors.
$rules = [['pattern' => 'password=\S+', 'replacement' => 'password=[redacted]']];
$check('redacts', RedactionRule::apply('login password=hunter2 now', $rules), 'login password=[redacted] now');
$check('redacts nested', RedactionRule::apply(['a' => ['b' => 'password=x'], 'n' => 5], $rules), ['a' => ['b' => 'password=[redacted]'], 'n' => 5]);
$check('redacts text that is not valid UTF-8', RedactionRule::apply("say \xff password=hunter2", $rules), "say \xff password=[redacted]");

// The basic rules: each pattern is valid, hides what it is for and leaves ordinary commands alone.
foreach (RedactionRule::BASIC as $rule) {
    $check('basic rule is valid: ' . $rule['name'], RedactionRule::isValid($rule['pattern']), true);
}
$basic = array_values(array_filter(RedactionRule::BASIC, fn (array $rule) => $rule['enabled']));
$all = RedactionRule::BASIC;
foreach ([
    ['/login hunter2', '/login [redacted]'],
    ['register hunter2 hunter2', 'register [redacted]'],
    ['/l hunter2', '/l [redacted]'],
    ['rcon_password "abc 123"', 'rcon_password [redacted]'],
    ['sv_setsteamaccount 0123456789ABCDEF', 'sv_setsteamaccount [redacted]'],
    ['set password=hunter2 now', 'set password=[redacted] now'],
    ['api_key: "abc123"', 'api_key: "[redacted]"'],
    ['https://x.example/file.zip?token=abc&v=2', 'https://x.example/file.zip?token=[redacted]&v=2'],
    ['https://bob:hunter2@x.example/a.zip', 'https://bob:[redacted]@x.example/a.zip'],
    ['https://discord.com/api/webhooks/123456/AbC-dEf_123', 'https://discord.com/api/webhooks/123456/[redacted]'],
    ['token ghp_' . str_repeat('a', 36), 'token [redacted]'],
    ['say hello everyone', 'say hello everyone'],
    ['log on', 'log on'],
    ['op Steve', 'op Steve'],
    ['/plugins/a.jar', '/plugins/a.jar'],
] as [$in, $out]) {
    $check('basic rules: ' . $in, RedactionRule::apply($in, $basic), $out);
}
$check('basic rules off by default: email', RedactionRule::apply('player@example.com', $basic), 'player@example.com');
$check('basic rules when on: email and ip', RedactionRule::apply('player@example.com 203.0.113.5:25565', $all), '[email] [ip]:25565');

// Secret startup variables lose their values; others, and empty values, stay.
$check('secret variable', RedactionRule::hideSecretVariable('server:startup.edit', ['variable' => 'RCON_PASS', 'old' => '', 'new' => 'x']), ['variable' => 'RCON_PASS', 'old' => '', 'new' => '[redacted]']);
$check('plain variable', RedactionRule::hideSecretVariable('server:startup.edit', ['variable' => 'MAX_PLAYERS', 'old' => '10', 'new' => '20']), ['variable' => 'MAX_PLAYERS', 'old' => '10', 'new' => '20']);
$check('other event', RedactionRule::hideSecretVariable('server:console.command', ['variable' => 'API_KEY', 'old' => 'a']), ['variable' => 'API_KEY', 'old' => 'a']);
ini_set('pcre.jit', '0');
ini_set('pcre.backtrack_limit', '100');
$check('fails closed on a regex error', RedactionRule::apply(str_repeat('ab ', 500) . '!=', [['pattern' => '(\w+\s?)+=', 'replacement' => '[redacted]']]), '[redacted]');

// Whitelabel: only a full #rrggbb becomes CSS, so nothing typed into .env can break out of the style tag.
$check('colour css', str_contains(Whitelabel::colourCss('#3b82f6'), '--primary-500:oklch('), true);
// It must outrank the Slate theme's html.dark variables, or the brand colour never reaches the theme's accent.
$check('colour css outranks html.dark', str_starts_with(Whitelabel::colourCss('#3b82f6'), '<style>:root:root{'), true);
foreach (['red', '#fff', '#3b82f6;}</style><script>', null] as $bad) {
    $check('colour refuses ' . json_encode($bad), Whitelabel::colourCss($bad), '');
}
$check('footer default', Whitelabel::footerText(null, 'My Panel', 2026), '© 2026 My Panel');
$check('footer year', Whitelabel::footerText('Hosted by Example {year}', 'x', 2027), 'Hosted by Example 2027');

// Game subdomains: the address players reach is a public IP when there is one; 0.0.0.0, :: and names that do not resolve never are.
$rc = \WindingDuke77\DutcNetwork\Subdomains\Records::class;
$resolve = fn (string $host): ?string => ['play.example.net' => '198.51.100.20', 'lan.example.net' => '10.0.0.9'][$host] ?? null;
$check('address: public IP', $rc::pickAddress(['203.0.113.10', 'x', 'node.example.net'], $resolve), '203.0.113.10');
$check('address: 0.0.0.0 uses the alias', $rc::pickAddress(['0.0.0.0', '198.51.100.7', null], $resolve), '198.51.100.7');
$check('address: alias name resolved', $rc::pickAddress(['0.0.0.0', 'play.example.net', null], $resolve), '198.51.100.20');
$check('address: private IP loses to a public node address', $rc::pickAddress(['10.0.0.5', null, 'play.example.net'], $resolve), '198.51.100.20');
$check('address: private only', $rc::pickAddress(['10.0.0.5', 'lan.example.net'], $resolve), '10.0.0.5');
$check('address: nothing usable', $rc::pickAddress(['0.0.0.0', '::', 'nowhere.example.net', ''], $resolve), null);

// Per-egg record rules (Admin, Subdomain Records): auto follows the egg's SRV feature, anything unknown acts as auto.
$names = fn (array $templates): array => array_map(fn (array $t) => $t['type'] . ' ' . $t['name'], $templates);
$check('rule auto, Minecraft egg', $names($rc::presetTemplates('auto', '_minecraft._tcp')), ['A {$subdomain}', 'SRV _minecraft._tcp.{$subdomain}']);
$check('rule auto, plain egg', $names($rc::presetTemplates('auto', null)), ['A {$subdomain}']);
$check('rule A only', $names($rc::presetTemplates('address', '_minecraft._tcp')), ['A {$subdomain}']);
$check('rule A + chosen SRV', $names($rc::presetTemplates('srv:_rust._udp', null)), ['A {$subdomain}', 'SRV _rust._udp.{$subdomain}']);
$check('rule CNAME', $rc::presetTemplates('cname', '_minecraft._tcp'), [['type' => 'CNAME', 'name' => '{$subdomain}', 'content' => '{$node_fqdn}']]);
$check('rule empty srv acts as auto', $names($rc::presetTemplates('srv:', '_minecraft._tcp')), ['A {$subdomain}', 'SRV _minecraft._tcp.{$subdomain}']);
$check('rule unknown acts as auto', $names($rc::presetTemplates('something', null)), ['A {$subdomain}']);

// Record templates (Edit records): placeholders filled in, each value checked before it reaches Cloudflare.
$vars = ['subdomain' => 'play.example.com', 'host_ip' => '203.0.113.10', 'port' => '25565', 'port_2' => '25566', 'env.QUERY_PORT' => '27015', 'node_fqdn' => 'node1.example.com'];
$check('preset SRV', $rc::build($rc::presetTemplates('auto', '_minecraft._tcp')[1], $vars), ['type' => 'SRV', 'name' => '_minecraft._tcp.play.example.com', 'data' => ['priority' => 0, 'weight' => 0, 'port' => 25565, 'target' => 'play.example.com']]);
$check('preset CNAME', $rc::build($rc::presetTemplates('cname', null)[0], $vars), ['type' => 'CNAME', 'name' => 'play.example.com', 'content' => 'node1.example.com']);
$check('template A', $rc::build(['type' => 'A', 'name' => 'voice.{$subdomain}', 'content' => '{$host_ip}'], $vars), ['type' => 'A', 'name' => 'voice.play.example.com', 'content' => '203.0.113.10']);
$check('template SRV from a startup variable', $rc::build(['type' => 'SRV', 'name' => '_q._udp.{$subdomain}', 'port' => '{$env.QUERY_PORT}', 'target' => '{$subdomain}'], $vars)['data']['port'] ?? null, 27015);
$check('template TXT', $rc::build(['type' => 'TXT', 'name' => '{$subdomain}', 'content' => 'port={$port_2}'], $vars)['content'] ?? null, 'port=25566');
$check('template refuses a hostname as A', is_string($rc::build(['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$subdomain}'], $vars)), true);
$check('template refuses 0.0.0.0', is_string($rc::build(['type' => 'A', 'name' => '{$subdomain}', 'content' => '0.0.0.0'], $vars)), true);
$check('template refuses a value the server lacks', is_string($rc::build(['type' => 'SRV', 'name' => '_q._udp.{$subdomain}', 'port' => '{$port_3}', 'target' => '{$subdomain}'], $vars)), true);
$check('templates: a preset is valid', $rc::templateErrors($rc::presetTemplates('srv:_rust._udp', null)), []);
$check('templates: SRV and TXT alone are valid', $rc::templateErrors([['type' => 'SRV', 'name' => '_q._udp.{$subdomain}', 'port' => '{$port}', 'target' => 'host.example.com'], ['type' => 'TXT', 'name' => '{$subdomain}', 'content' => 'x']]), []);
$check('templates: none is refused', count($rc::templateErrors([])), 1);
$check('templates refuse a name outside the subdomain', count($rc::templateErrors([['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$host_ip}'], ['type' => 'A', 'name' => 'other.example.com', 'content' => '{$host_ip}']])), 1);
$check('templates refuse an unknown placeholder', count($rc::templateErrors([['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$hostip}']])), 1);
$check('templates refuse a duplicate', count($rc::templateErrors([['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$host_ip}'], ['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$ip}']])), 1);

// Migrations: Pelican's servers, users, eggs, nodes, allocations and subusers ids are INT UNSIGNED. A BIGINT key
// (foreignId) to them installs on SQLite and PostgreSQL, but MySQL and MariaDB refuse it, as with 1.0.0's games tables.
$bigKeys = function (string $code): array {
    $keys = [];
    // foreignId('server_id')->...->constrained(): the table is the one named, else the column's name made plural.
    preg_match_all("/foreignId\('(\w+)'\)(?:->(?!constrained)\w+\([^)]*\))*->constrained\((?:'(\w+)')?/", $code, $found, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
    foreach ($found as [, $column, $table]) {
        $keys[] = [$column, $table ?? preg_replace('/_id$/', '', $column) . 's'];
    }
    // A BIGINT column given its key on a separate line.
    preg_match_all("/(?:foreignId|unsignedBigInteger|bigInteger)\('(\w+)'\)/", $code, $big);
    preg_match_all("/foreign\('(\w+)'\)->references\('id'\)->on\('(\w+)'\)/", $code, $found, PREG_SET_ORDER);
    foreach ($found as [, $column, $table]) {
        if (in_array($column, $big[1], true)) {
            $keys[] = [$column, $table];
        }
    }

    return array_values(array_filter($keys, fn (array $key) => in_array($key[1], ['servers', 'users', 'eggs', 'nodes', 'allocations', 'subusers'], true)));
};
$check('key check catches foreignId to servers', $bigKeys("\$table->foreignId('server_id')->constrained()->cascadeOnDelete();"), [['server_id', 'servers']]);
$check('key check catches a separate key', $bigKeys("\$table->unsignedBigInteger('user_id');\n\$table->foreign('user_id')->references('id')->on('users');"), [['user_id', 'users']]);
$check('key check allows BIGINT tables', $bigKeys("\$table->foreignId('backup_id')->constrained('backups'); \$table->foreignId('gateway_id')->constrained('dutc_network_gateways');"), []);
$check('key check allows INT keys', $bigKeys("\$table->unsignedInteger('server_id');\n\$table->foreign('server_id')->references('id')->on('servers');"), []);
foreach (glob(__DIR__ . '/../plugins/*/database/migrations/*.php') as $file) {
    $check('MySQL-safe keys in ' . basename(dirname($file, 3)) . '/' . basename($file), $bigKeys((string) file_get_contents($file)), []);
}

// The Pelican hub refuses a version whose code names some file and process functions, comments included ("a billing
// system (WHMCS)" reads as system()). These are the ones it refused in 1.0.2, plus the shell ones.
$hubBanned = fn (string $code): array => preg_match_all('/\b(system|copy|unlink|fwrite|exec|shell_exec|passthru|proc_open|popen)\s*\(/', $code, $m) ? $m[1] : [];
$check('hub check catches a comment and a call', $hubBanned("/** for a billing system (WHMCS) */\n@unlink(\$f); File::delete(\$f);"), ['system', 'unlink']);
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../plugins', FilesystemIterator::SKIP_DOTS)) as $file) {
    if (preg_match('/\.(php|js)$/', $file->getFilename())) {
        $check('hub-safe code in ' . $file->getPathname(), $hubBanned((string) file_get_contents($file->getPathname())), []);
    }
}

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
