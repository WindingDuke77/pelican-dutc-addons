<?php

// Checks for the rules that decide which addresses, paths, log text and branding values get through.
// Runs against a Pelican install's autoloader (for the Laravel and Filament base classes) with this repo's code:
//   php tests/run.php /var/www/pelican      (deploy.sh runs it before every deploy)

use WindingDuke77\DutcGames\Models\LibraryMod;
use WindingDuke77\DutcAdmin\Models\RedactionRule;
use WindingDuke77\DutcFiles\Filament\Server\Widgets\FolderTree;
use WindingDuke77\DutcFiles\Services\GitImporter;
use WindingDuke77\DutcPanel\Whitelabel;

$panel = rtrim($argv[1] ?? '/var/www/pelican', '/');
$loader = require "$panel/vendor/autoload.php";
foreach (['dutc-theme' => 'DutcTheme', 'dutc-files' => 'DutcFiles', 'dutc-servers' => 'DutcServers', 'dutc-admin' => 'DutcAdmin', 'dutc-panel' => 'DutcPanel', 'dutc-network' => 'DutcNetwork', 'dutc-metrics' => 'DutcMetrics', 'dutc-games' => 'DutcGames'] as $dir => $namespace) {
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

// Mod paths may not climb out of the server folder.
foreach (['mods', 'plugins/sub', 'x.jar', 'a..b'] as $ok) {
    $check("safePath allows $ok", LibraryMod::safePath($ok), true);
}
foreach (['', '..', '../x', 'a/../b', 'a/..', '/etc', 'a\\b', "a\0b"] as $bad) {
    $check('safePath refuses ' . json_encode($bad), LibraryMod::safePath($bad), false);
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
ini_set('pcre.jit', '0');
ini_set('pcre.backtrack_limit', '100');
$check('fails closed on a regex error', RedactionRule::apply(str_repeat('ab ', 500) . '!=', [['pattern' => '(\w+\s?)+=', 'replacement' => '[redacted]']]), '[redacted]');

// Whitelabel: only a full #rrggbb becomes CSS, so nothing typed into .env can break out of the style tag.
$check('colour css', str_contains(Whitelabel::colourCss('#3b82f6'), '--primary-500:oklch('), true);
foreach (['red', '#fff', '#3b82f6;}</style><script>', null] as $bad) {
    $check('colour refuses ' . json_encode($bad), Whitelabel::colourCss($bad), '');
}
$check('footer default', Whitelabel::footerText(null, 'My Panel', 2026), '© 2026 My Panel');
$check('footer year', Whitelabel::footerText('Hosted by Example {year}', 'x', 2027), 'Hosted by Example 2027');

// Subdomain pairs: the address record DNS gets must be a real public-style address of the right family.
$check('pair A', \WindingDuke77\DutcNetwork\Subdomains\PairedRecords::addressRecord('j.example.com', '203.0.113.10'), ['type' => 'A', 'name' => 'j.example.com', 'content' => '203.0.113.10']);
$check('pair AAAA', \WindingDuke77\DutcNetwork\Subdomains\PairedRecords::addressRecord('j.example.com', '2001:db8::1')['type'] ?? null, 'AAAA');
foreach (['0.0.0.0', '::', 'node.example.com', '', null] as $bad) {
    $check('pair refuses ' . json_encode($bad), \WindingDuke77\DutcNetwork\Subdomains\PairedRecords::addressRecord('j.example.com', $bad), null);
}

// Per-egg record rules (Admin, Subdomain Records): auto follows the egg's SRV feature, anything unknown acts as auto.
$plan = fn (string $rule, ?string $egg) => \WindingDuke77\DutcNetwork\Subdomains\PairedRecords::planFor($rule, $egg);
$check('rule auto, Minecraft egg', $plan('auto', '_minecraft._tcp'), ['main' => 'address', 'srv' => '_minecraft._tcp']);
$check('rule auto, plain egg', $plan('auto', null), ['main' => 'address', 'srv' => null]);
$check('rule A only', $plan('address', '_minecraft._tcp'), ['main' => 'address', 'srv' => null]);
$check('rule A + chosen SRV', $plan('srv:_rust._udp', null), ['main' => 'address', 'srv' => '_rust._udp']);
$check('rule CNAME', $plan('cname', '_minecraft._tcp'), ['main' => 'cname', 'srv' => null]);
$check('rule empty srv acts as auto', $plan('srv:', '_minecraft._tcp'), ['main' => 'address', 'srv' => '_minecraft._tcp']);
$check('rule unknown acts as auto', $plan('something', null), ['main' => 'address', 'srv' => null]);

// Record templates (Edit records): placeholders filled in, each value checked before it reaches Cloudflare.
$pr = \WindingDuke77\DutcNetwork\Subdomains\PairedRecords::class;
$vars = ['subdomain' => 'play.example.com', 'host_ip' => '203.0.113.10', 'port' => '25565', 'port_2' => '25566', 'env.QUERY_PORT' => '27015'];
$check('preset SRV keeps the old records', $pr::build($pr::presetTemplates('auto', '_minecraft._tcp')[1], $vars), ['type' => 'SRV', 'name' => '_minecraft._tcp.play.example.com', 'data' => ['priority' => 0, 'weight' => 0, 'port' => 25565, 'target' => 'play.example.com']]);
$check('template A', $pr::build(['type' => 'A', 'name' => 'voice.{$subdomain}', 'content' => '{$host_ip}'], $vars), ['type' => 'A', 'name' => 'voice.play.example.com', 'content' => '203.0.113.10']);
$check('template SRV from a startup variable', $pr::build(['type' => 'SRV', 'name' => '_q._udp.{$subdomain}', 'port' => '{$env.QUERY_PORT}', 'target' => '{$subdomain}'], $vars)['data']['port'] ?? null, 27015);
$check('template TXT', $pr::build(['type' => 'TXT', 'name' => '{$subdomain}', 'content' => 'port={$port_2}'], $vars)['content'] ?? null, 'port=25566');
$check('template refuses a hostname as A', is_string($pr::build(['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$subdomain}'], $vars)), true);
$check('template refuses a value the server lacks', is_string($pr::build(['type' => 'SRV', 'name' => '_q._udp.{$subdomain}', 'port' => '{$port_3}', 'target' => '{$subdomain}'], $vars)), true);
$check('templates: a preset is valid', $pr::templateErrors($pr::presetTemplates('srv:_rust._udp', null)), []);
$check('templates need the main record', count($pr::templateErrors([['type' => 'TXT', 'name' => '{$subdomain}', 'content' => 'x']])), 1);
$check('templates refuse a name outside the subdomain', count($pr::templateErrors([['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$host_ip}'], ['type' => 'A', 'name' => 'other.example.com', 'content' => '{$host_ip}']])), 1);
$check('templates refuse an unknown placeholder', count($pr::templateErrors([['type' => 'A', 'name' => '{$subdomain}', 'content' => '{$hostip}']])), 1);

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
