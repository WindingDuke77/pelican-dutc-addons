<?php

// Checks for the audit log CSV, egg updates and bulk power. Runs against a Pelican install's autoloader with this
// plugin's code:
//   php plugins/dutc-admin/tests/checks.php /var/www/pelican

use App\Enums\EggFormat;
use App\Models\Egg;
use App\Services\Eggs\Sharing\EggImporterService;
use WindingDuke77\DutcAdmin\Filament\Admin\AuditExport;
use WindingDuke77\DutcAdmin\Jobs\BulkPower;
use WindingDuke77\DutcAdmin\Services\EggUpdates;

$panel = rtrim($argv[1] ?? '/var/www/pelican', '/');
$loader = require "$panel/vendor/autoload.php";
$loader->setPsr4('WindingDuke77\\DutcAdmin\\', __DIR__ . '/../src/');

$failed = 0;
$check = function (string $name, mixed $actual, mixed $expected) use (&$failed): void {
    if ($actual !== $expected) {
        $failed++;
        echo "FAIL $name\n  expected " . var_export($expected, true) . "\n  got      " . var_export($actual, true) . "\n";
    }
};

// CSV: commas, quotes and new lines are quoted; text a spreadsheet would run as a formula stays text.
$check('csv plain', AuditExport::csvLine(['a', 'b c', null, 5]), "a,b c,,5\r\n");
$check('csv comma', AuditExport::csvLine(['a,b']), "\"a,b\"\r\n");
$check('csv quote', AuditExport::csvLine(['say "hi"']), "\"say \"\"hi\"\"\"\r\n");
$check('csv new line', AuditExport::csvLine(["a\nb"]), "\"a\nb\"\r\n");
$check('csv formula', AuditExport::csvLine(['=HYPERLINK("x")', '+1', '-2', '@SUM(A1)']), "\"'=HYPERLINK(\"\"x\"\")\",'+1,'-2,'@SUM(A1)\r\n");

// Egg updates: both sides go through Pelican's own parse, so a PTDL_v2 file with \r\n and string config equals the
// same egg as the panel exports it. Fixtures only, nothing is fetched.
$parse = fn (array $egg): array => (new ReflectionClass(EggImporterService::class))->newInstanceWithoutConstructor()->parse(json_encode($egg), EggFormat::JSON);
$remote = [
    'meta' => ['version' => 'PTDL_v2'],
    'name' => 'Paper',
    'startup' => "java -Xms128M  -jar {{SERVER_JARFILE}}\r\n",
    'config' => [
        'files' => "{\r\n    \"server.properties\": {\r\n        \"parser\": \"properties\",\r\n        \"find\": {\"server-port\": \"{{server.build.default.port}}\"}\r\n    }\r\n}",
        'startup' => "{\r\n    \"done\": \")! For help, type \"\r\n}",
        'logs' => '{}',
        'stop' => 'stop',
    ],
    'scripts' => ['installation' => ['script' => "#!/bin/bash\r\ncd /mnt/server\r\necho done\r\n", 'container' => 'ghcr.io/pelican-eggs/installers:debian', 'entrypoint' => 'bash']],
    'docker_images' => ['Java 21' => 'ghcr.io/pelican-eggs/yolks:java_21'],
    'variables' => [['name' => 'Jar', 'env_variable' => 'SERVER_JARFILE', 'default_value' => 'server.jar', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'required|string|max:20']],
];
$local = [
    'meta' => ['version' => Egg::EXPORT_VERSION],
    'name' => 'Paper',
    'startup_commands' => ['Default' => 'java -Xms128M -jar {{SERVER_JARFILE}}'],
    'config' => [
        'files' => ['server.properties' => ['parser' => 'properties', 'find' => ['server-port' => '{{server.allocations.default.port}}']]],
        'startup' => ['done' => ')! For help, type '],
        'logs' => [],
        'stop' => 'stop',
    ],
    'scripts' => ['installation' => ['script' => "#!/bin/bash\ncd /mnt/server\necho done", 'container' => 'ghcr.io/pelican-eggs/installers:debian', 'entrypoint' => 'bash']],
    'docker_images' => ['Java 21' => 'ghcr.io/pelican-eggs/yolks:java_21'],
    'variables' => [['name' => 'Jar', 'env_variable' => 'SERVER_JARFILE', 'default_value' => 'server.jar', 'user_viewable' => 1, 'user_editable' => 1, 'rules' => ['required', 'string', 'max:20']]],
];
$localParts = EggUpdates::parts($parse($local));
$check('egg: same egg, other whitespace and format', EggUpdates::diff($localParts, EggUpdates::parts($parse($remote))), []);

$changed = $remote;
$changed['scripts']['installation']['script'] .= "echo more\r\n";
$changed['startup'] = 'java -Xmx1G -jar {{SERVER_JARFILE}}';
$changed['docker_images']['Java 25'] = 'ghcr.io/pelican-eggs/yolks:java_25';
$changed['variables'][0]['default_value'] = 'paper.jar';
$changed['variables'][] = ['name' => 'Licence key', 'env_variable' => 'LICENCE', 'default_value' => '', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'required|string'];
$changed['variables'][] = ['name' => 'MOTD', 'env_variable' => 'MOTD', 'default_value' => '', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'nullable|string'];
$check('egg: what changed', EggUpdates::diff($localParts, EggUpdates::parts($parse($changed))), [
    ['text' => 'Startup command changed', 'warn' => false],
    ['text' => 'Install script changed', 'warn' => false],
    ['text' => 'Docker images changed', 'warn' => false],
    ['text' => 'New variable LICENCE (Licence key). It is required and has no default, so each server needs a value.', 'warn' => true],
    ['text' => 'New variable MOTD (MOTD)', 'warn' => false],
    ['text' => 'Changed variable SERVER_JARFILE: default', 'warn' => false],
]);

$removed = $remote;
$removed['variables'] = [];
$removed['config']['stop'] = '^C';
$check('egg: removed variable and stop', EggUpdates::diff($localParts, EggUpdates::parts($parse($removed))), [
    ['text' => 'Stop command changed', 'warn' => false],
    ['text' => 'Removed variable SERVER_JARFILE. Servers lose their value for it.', 'warn' => false],
]);
$check('egg: changes are escaped', (string) EggUpdates::changesHtml([['text' => '<b>', 'warn' => true]]), '<ul class="dutc-egg-changes"><li class="dutc-warn">&lt;b&gt;</li></ul>');

// Bulk power: names past 20 are counted, servers go out 5 at a time, one summary at the end.
$names = array_map(fn (int $i) => "s$i", range(1, 23));
$check('names: under the limit', BulkPower::nameList(['a', 'b']), 'a, b');
$check('names: exactly 20', BulkPower::nameList(array_slice($names, 0, 20)), implode(', ', array_slice($names, 0, 20)));
$check('names: and N more', BulkPower::nameList($names), implode(', ', array_slice($names, 0, 20)) . ' and 3 more');
$check('batches of 5', BulkPower::batches([1, 2, 3, 4, 5, 6, '7', 7]), [[1, 2, 3, 4, 5], [6, 7]]);
$check('batches: none', BulkPower::batches([]), []);
$check('summary: all worked', BulkPower::summary('start', ['ok' => ['a', 'b'], 'failed' => [], 'skipped' => []]), ['Start sent to 2 of 2 servers', '']);
$check('summary: failed and skipped', BulkPower::summary('kill', ['ok' => [], 'failed' => ['a'], 'skipped' => ['b (suspended)']]), ['Kill sent to 0 of 2 servers', 'Failed: a. Skipped: b (suspended).']);
$check('summary: one server', BulkPower::summary('stop', ['ok' => ['a'], 'failed' => [], 'skipped' => []])[0], 'Stop sent to 1 of 1 server');

echo $failed ?"$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
