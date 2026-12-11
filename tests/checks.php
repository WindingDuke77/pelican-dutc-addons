<?php

// Checks for Search text, the trash, Check before save, File history and Disk use. Runs against a Pelican install's autoloader with this plugin's code:
//   php plugins/dutc-files/tests/checks.php /var/www/pelican

use WindingDuke77\DutcFiles\Services\DiskUse;
use WindingDuke77\DutcFiles\Services\FileHistory;
use WindingDuke77\DutcFiles\Services\SaveCheck;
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

// Check before save: JSON and YAML that do not parse are named, with the line; anything else passes.
$check('json valid', SaveCheck::problem('config/a.json', "{\n  \"a\": [1, 2.5e3, true, null],\n  \"b\": \"x\\\"y\"\n}"), null);
$check('json broken', SaveCheck::problem('a.json', "{\n  \"a\": 1,\n  \"b\": ,\n  \"c\": 3\n}"), 'The JSON is not valid at line 3.');
$check('json trailing comma', SaveCheck::problem('A.JSON', "{\n  \"a\": 1,\n}"), 'The JSON is not valid at line 3.');
$check('json missing comma', SaveCheck::problem('a.json', "[\n  1\n  2\n]"), 'The JSON is not valid at line 3.');
$check('json text after the end', SaveCheck::problem('a.json', "{}\n\nx"), 'The JSON is not valid at line 3.');
$check('json too deep', SaveCheck::problem('a.json', str_repeat('[', 600) . str_repeat(']', 600)), 'The JSON is not valid.');
$check('yaml valid', SaveCheck::problem('config.yml', "server:\n  port: 25565\n  motd: \"Hi\"\nlist:\n  - a\n  - b\n"), null);
$check('yaml custom tag', SaveCheck::problem('secrets.yaml', "password: !secret db_password\n"), null);
$yaml = SaveCheck::problem('config.yaml', "a: 1\nb: [1, 2\nc: 3\n");
$check('yaml broken names a line', is_string($yaml) && str_contains($yaml, 'at line '), true);
$check('yaml broken line', SaveCheck::problem('config.yml', "a:\n  b: 1\n c: 2\n"), 'Indentation problem at line 3 (near " c: 2").');
$check('empty json', SaveCheck::problem('a.json', ''), null);
$check('blank yaml', SaveCheck::problem('a.yml', " \n\n"), null);
$check('other type skipped', SaveCheck::problem('server.properties', '{ not json'), null);
$check('no extension skipped', SaveCheck::problem('json', '{'), null);

// File history: one spelling per path, only text that changes and fits is kept, and only the newest 10 stay.
$check('history key adds the slash', FileHistory::key('config/server.properties'), '/config/server.properties');
$check('history key folds slashes', FileHistory::key('//config//a.yml/'), '/config/a.yml');
$check('history keeps a change', FileHistory::worthKeeping('/a.yml', "a: 1\n", "a: 2\n", null), true);
$check('history skips no change', FileHistory::worthKeeping('/a.yml', "a: 1\n", "a: 1\n", null), false);
$check('history skips the newest again', FileHistory::worthKeeping('/a.yml', "a: 1\n", "a: 2\n", "a: 1\n"), false);
$check('history skips empty', FileHistory::worthKeeping('/a.yml', '', 'x', null), false);
$check('history keeps 1 MiB', FileHistory::worthKeeping('/a.txt', str_repeat('x', FileHistory::MAX_BYTES), 'y', null), true);
$check('history skips over 1 MiB', FileHistory::worthKeeping('/a.txt', str_repeat('x', FileHistory::MAX_BYTES + 1), 'y', null), false);
$check('history skips binary', FileHistory::worthKeeping('/a.dat', "a\0b", 'y', null), false);
$check('history skips a long path', FileHistory::worthKeeping('/' . str_repeat('a', 700), 'x', 'y', null), false);
$check('history prune none', FileHistory::overflow(range(10, 1)), []);
$check('history prune oldest', FileHistory::overflow(range(12, 1)), [2, 1]);

// Disk use: a folder counts every file below it, and the biggest come first.
$files = ['/world/region/r.0.mca' => 300, '/world/level.dat' => 20, '/plugins/a.jar' => 100, '/server.jar' => 500, '/world/region/r.1.mca' => 200, '/empty.txt' => 0];
$folders = ['/world', '/world/region', '/plugins', '/logs'];
$check('disk folder sizes', DiskUse::folderSizes('', $files, $folders), ['/world' => 520, '/world/region' => 500, '/plugins' => 100, '/logs' => 0]);
$check('disk folder sizes below a folder', DiskUse::folderSizes('/world/', ['/world/region/r.0.mca' => 300, '/world/level.dat' => 20], ['/world/region']), ['/world/region' => 300]);
$check('disk top folders', DiskUse::top(DiskUse::folderSizes('', $files, $folders), 2), [['path' => '/world', 'size' => 520], ['path' => '/world/region', 'size' => 500]]);
$check('disk top files skip empty', array_column(DiskUse::top($files, 20), 'path'), ['/server.jar', '/world/region/r.0.mca', '/world/region/r.1.mca', '/plugins/a.jar', '/world/level.dat']);
$check('disk top ties by name', DiskUse::top(['/b' => 5, '/a' => 5], 20), [['path' => '/a', 'size' => 5], ['path' => '/b', 'size' => 5]]);

echo $failed ?"$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
