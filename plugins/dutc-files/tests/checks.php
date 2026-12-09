<?php

// Checks for Search text and the trash. Runs against a Pelican install's autoloader with this plugin's code:
//   php plugins/dutc-files/tests/checks.php /var/www/pelican

use WindingDuke77\DutcFiles\Services\TextSearch;
use WindingDuke77\DutcFiles\Services\Trash;

$panel = rtrim($argv[1] ?? '/var/www/pelican', '/');
$loader = require "$panel/vendor/autoload.php";
$loader->setPsr4('WindingDuke77\\DutcFiles\\', __DIR__ . '/../src/');

$failed = 0;
$check = function (string $name, mixed $actual, mixed $expected) use (&$failed): void {
    if ($actual !== $expected) {
        $failed++;
        echo "FAIL $name\n  expected " . var_export($expected, true) . "\n  got      " . var_export($actual, true) . "\n";
    }
};

// Folders: big ones with nothing worth searching are skipped.
$check('folder config', TextSearch::wantsFolder('config'), true);
$check('folder plugins', TextSearch::wantsFolder('plugins'), true);
foreach (['.git', 'node_modules', 'logs', 'Cache', '.dutc-trash', 'world', 'world_nether', 'World_the_end'] as $folder) {
    $check("folder skipped: $folder", TextSearch::wantsFolder($folder), false);
}

// Files: text types only, up to the size limit.
$check('file properties', TextSearch::wantsFile('server.properties', 1200), true);
$check('file YAML upper case', TextSearch::wantsFile('Config.YML', 10), true);
$check('file too big', TextSearch::wantsFile('big.json', TextSearch::MAX_BYTES + 1), false);
foreach (['server.jar', 'latest.log', 'level.dat', 'region.mca', 'README'] as $file) {
    $check("file skipped: $file", TextSearch::wantsFile($file, 10), false);
}

// Matching: plain text ignores case; a bad regex is refused, not run.
$text = "motd=Hello\r\nmax-players=20\nonline-mode=true\nMAX-PLAYERS again";
$check('plain', TextSearch::matchLines($text, TextSearch::matcher('max-players', false), 10), [['line' => 2, 'text' => 'max-players=20'], ['line' => 4, 'text' => 'MAX-PLAYERS again']]);
$check('limit', count(TextSearch::matchLines($text, TextSearch::matcher('max-players', false), 1)), 1);
$check('regex', TextSearch::matchLines($text, TextSearch::matcher('^online-mode=(true|false)$', true), 10), [['line' => 3, 'text' => 'online-mode=true']]);
$check('regex with ~', TextSearch::matchLines('a~b', TextSearch::matcher('a~b', true), 10), [['line' => 1, 'text' => 'a~b']]);
$check('bad regex', TextSearch::matcher('(unclosed', true), null);
$check('long line cut', mb_strlen(TextSearch::matchLines(str_repeat('x', 500), TextSearch::matcher('x', false), 1)[0]['text']), 200);

// Trash records a deleted path takes with it: all, one slot, one item, or none.
$check('trash root', Trash::recordsAt('/.dutc-trash'), []);
$check('trash root, no slash', Trash::recordsAt('.dutc-trash/'), []);
$check('whole slot', Trash::recordsAt('/.dutc-trash/01abc'), ['01abc']);
$check('one item', Trash::recordsAt('/.dutc-trash/01abc/world'), ['01abc', 'world']);
$check('one item, doubled slash', Trash::recordsAt('//.dutc-trash//01abc/world'), ['01abc', 'world']);
$check('file inside an item', Trash::recordsAt('/.dutc-trash/01abc/world/level.dat'), null);
$check('outside the trash', Trash::recordsAt('/world'), null);
$check('trash-like name', Trash::recordsAt('/.dutc-trash-old/01abc'), null);
$check('trash folder deeper down', Trash::recordsAt('/plugins/.dutc-trash/01abc'), null);
$check('server root', Trash::recordsAt('/'), null);

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
