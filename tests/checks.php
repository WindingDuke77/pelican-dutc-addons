<?php

// Checks for DUTC Servers' own rules: split maths, tar reading, the paths a restore may write to, crash alerts,
// game detection, the player queries, idle shutdown and schedule templates.
// Runs against a Pelican install's autoloader with this plugin's code, as deploy.sh runs tests/run.php:
//   php plugins/dutc-servers/tests/checks.php /var/www/pelican

use WindingDuke77\DutcServers\Backups\BackupFiles;
use WindingDuke77\DutcServers\Backups\TarReader;
use WindingDuke77\DutcServers\BackupFirst;
use WindingDuke77\DutcServers\CrashWatch;
use WindingDuke77\DutcServers\Games;
use WindingDuke77\DutcServers\IdleWatch;
use WindingDuke77\DutcServers\Query\MinecraftPing;
use WindingDuke77\DutcServers\Query\SourceQuery;
use WindingDuke77\DutcServers\ScheduleTemplates;
use WindingDuke77\DutcServers\Splitter;

$panel = rtrim($argv[1] ?? '/var/www/pelican', '/');
$loader = require "$panel/vendor/autoload.php";
$loader->setPsr4('WindingDuke77\\DutcServers\\', __DIR__ . '/../src/');

$failed = 0;
$check = function (string $name, mixed $actual, mixed $expected) use (&$failed): void {
    if ($actual !== $expected) {
        $failed++;
        echo "FAIL $name\n  expected " . var_export($expected, true) . "\n  got      " . var_export($actual, true) . "\n";
    }
};
$throws = function (string $name, callable $work) use (&$failed): void {
    try {
        $work();
        $failed++;
        echo "FAIL $name\n  expected an error, got none\n";
    } catch (Throwable) {
    }
};

// Backup first: only with permission and a free slot.
$check('backup: free slot', BackupFirst::refusal(true, 3, 2), null);
$check('backup: no slots', is_string(BackupFirst::refusal(true, 0, 0)), true);
$check('backup: all slots used', is_string(BackupFirst::refusal(true, 3, 3)), true);
$check('backup: more used than the limit', is_string(BackupFirst::refusal(true, 2, 5)), true);
$check('backup: no permission', is_string(BackupFirst::refusal(false, 3, 0)), true);

// Splitting: both servers keep the minimums, unlimited memory or disk refuses, unlimited CPU is shared.
$min = ['memory' => 512, 'disk' => 1024, 'cpu' => 50];
$limits = fn (int $memory, int $disk, int $cpu) => ['memory' => $memory, 'disk' => $disk, 'cpu' => $cpu];
$check('split moves the amounts', Splitter::plan($limits(4096, 10240, 200), $limits(1024, 2048, 50), $min), ['parent' => $limits(3072, 8192, 150), 'child' => $limits(1024, 2048, 50)]);
$check('split leaves exactly the minimum', Splitter::plan($limits(2048, 4096, 100), $limits(1536, 3072, 50), $min)['parent'] ?? null, $limits(512, 1024, 50));
$check('unlimited CPU is shared', Splitter::plan($limits(2048, 4096, 0), $limits(1024, 2048, 75), $min), ['parent' => $limits(1024, 2048, 0), 'child' => $limits(1024, 2048, 0)]);
foreach ([
    'unlimited memory' => [$limits(0, 4096, 100), $limits(1024, 2048, 50)],
    'unlimited disk' => [$limits(2048, 0, 100), $limits(1024, 2048, 50)],
    'new server below minimum' => [$limits(4096, 10240, 200), $limits(256, 2048, 50)],
    'parent left below minimum' => [$limits(2048, 10240, 200), $limits(1600, 2048, 50)],
    'too small to split' => [$limits(800, 10240, 200), $limits(400, 2048, 50)],
    'cpu below minimum' => [$limits(4096, 10240, 200), $limits(1024, 2048, 10)],
    'takes all the cpu' => [$limits(4096, 10240, 100), $limits(1024, 2048, 100)],
    'negative amount' => [$limits(4096, 10240, 200), $limits(-1024, 2048, 50)],
    'more than it has' => [$limits(4096, 10240, 200), $limits(8192, 2048, 50)],
] as $name => [$parent, $take]) {
    $check("split refuses $name", is_string(Splitter::plan($parent, $take, $min)), true);
}
// A minimum of 0 must not let a server end up with 0, which Pelican reads as unlimited.
$check('split never leaves 0', is_string(Splitter::plan($limits(1024, 1024, 0), $limits(1024, 512, 0), ['memory' => 0, 'disk' => 0, 'cpu' => 0])), true);

// Paths: archive names and typed folders may not climb out of the server folder.
foreach (['world' => 'world', './world/region/' => 'world/region', '/plugins//x.jar' => 'plugins/x.jar', '' => '', '.' => '', 'a..b/c' => 'a..b/c'] as $in => $out) {
    $check('clean ' . json_encode($in), BackupFiles::clean((string) $in), $out);
}
foreach (['..', '../etc/passwd', 'world/../../x', 'a/..', "a\0b", 'a\\b'] as $bad) {
    $check('clean refuses ' . json_encode($bad), BackupFiles::clean($bad), null);
}
$check('restore file', BackupFiles::relative('world/level.dat', 'world/level.dat'), 'level.dat');
$check('restore folder item', BackupFiles::relative('saves/world', 'saves/world/region/r.0.0.mca'), 'world/region/r.0.0.mca');
$check('restore folder itself', BackupFiles::relative('world', 'world'), 'world');
$check('restore skips a look-alike folder', BackupFiles::relative('world', 'world_nether/level.dat'), null);
$check('restore skips others', BackupFiles::relative('world', 'server.properties'), null);

// Tar: headers built by hand to the ustar, pax and GNU layouts, then read back through gzip.
$block = function (string $name, string $type, string $data = '', string $prefix = '', string $magic = "ustar\x0000"): string {
    $header = str_pad($name, 100, "\0") . "0000644\0" . "0000000\0" . "0000000\0" . sprintf('%011o', strlen($data)) . "\0" . sprintf('%011o', 1700000000) . "\0"
        . '        ' . $type . str_repeat("\0", 100) . $magic . str_repeat("\0", 80) . str_pad($prefix, 155, "\0") . str_repeat("\0", 12);
    $header = substr_replace($header, sprintf('%06o', array_sum(unpack('C*', $header))) . "\0 ", 148, 8);

    return $header . str_pad($data, (int) ceil(strlen($data) / 512) * 512, "\0");
};
$paxRecord = function (string $key, string $value): string {
    $body = " $key=$value\n";
    $length = strlen($body) + 1;
    while (strlen($length . $body) !== $length) {
        $length++;
    }

    return $length . $body;
};
$long = 'mods/' . str_repeat('a', 120) . '.jar';
$gnuLong = 'config/' . str_repeat('b', 110) . '.toml';
$tar = $block('.pelicanconfig', '0', '{}')
    . $block('./world/', '5')
    . $block('world/level.dat', '0', 'hello world')
    . $block('name.txt', '0', 'prefixed', 'very/deep')
    . $block('PaxHeaders/x', 'x', $paxRecord('path', $long) . $paxRecord('mtime', '1700000500.25'))
    . $block('ignored-short-name', '0', str_repeat('j', 700))
    . $block('././@LongLink', 'L', $gnuLong . "\0", '', "ustar  \0")
    . $block(substr($gnuLong, 0, 100), '0', 'gnu', '', "ustar  \0")
    . $block('world/link', '2')
    . $block('../escape.txt', '0', 'nope')
    . str_repeat("\0", 1024);
$reader = function (string $compressed, int $chunk = 7): TarReader {
    return new TarReader(function () use (&$compressed, $chunk): string {
        $part = substr($compressed, 0, $chunk);
        $compressed = (string) substr($compressed, $chunk);

        return $part;
    });
};

$listed = [];
$contents = [];
$archive = $reader(gzencode($tar));
foreach ($archive->entries() as $entry) {
    $listed[] = [$entry['path'], $entry['type'], $entry['size']];
    if ($entry['path'] === 'world/level.dat') {
        $contents[] = $archive->data(5) . '|' . $archive->data(); // read in two parts
    }
    if ($entry['path'] === $long) {
        $contents[] = $archive->data(3); // partly read; the rest is skipped
        $check('pax mtime', $entry['mtime'], 1700000500);
    }
}
$check('tar entries', $listed, [
    ['.pelicanconfig', 'file', 2],
    ['./world/', 'dir', 0],
    ['world/level.dat', 'file', 11],
    ['very/deep/name.txt', 'file', 8],
    [$long, 'file', 700],
    [$gnuLong, 'file', 3],
    ['world/link', 'other', 0],
    ['../escape.txt', 'file', 4],
]);
$check('tar contents', $contents, ['hello| world', 'jjj']);
$check('ustar mtime', iterator_to_array($reader(gzencode($tar))->entries(), false)[2]['mtime'] ?? null, 1700000000);
$check('base-256 size', TarReader::number("\x80" . str_repeat("\0", 9) . "\x02\x00"), 512);
$check('octal size', TarReader::number("00000001000\0"), 512);
$throws('tar refuses a damaged header', fn () => iterator_to_array($reader(gzencode(substr_replace($tar, 'X', 1030, 1)))->entries()));
$throws('tar refuses a cut-off archive', fn () => iterator_to_array($reader(gzencode(substr($tar, 0, 1600)))->entries()));
$throws('tar refuses data that is not gzip', fn () => iterator_to_array($reader($tar)->entries()));

// The listing: folders the archive leaves out are added, sizes add up, unsafe and special entries are left out.
$tree = BackupFiles::index($reader(gzencode($tar))->entries(), 100);
$check('index top', array_keys($tree['']), ['world', 'very', 'mods', 'config']);
$check('index folder size', $tree['']['world'], [true, 11, 1700000000]);
$check('index file', $tree['world']['level.dat'], [false, 11, 1700000000]);
$check('index implicit folders', isset($tree['very/deep']['name.txt']), true);
$check('index leaves out links', isset($tree['world']['link']), false);
$throws('index stops at the most entries', fn () => BackupFiles::index($reader(gzencode($tar))->entries(), 3));

// Crash alerts: running to stopped, held until Wings' late activity is in, never while busy or when the node is silent.
$judge = fn (?array $last, ?string $state, bool $busy = false, int $now = 1000, ?int $uptime = null) => CrashWatch::judge($last, $state, $busy, $now, $uptime);
$kept = fn (?string $state, ?int $stopped = null, ?int $uptime = null, bool $restarted = false) => ['state' => $state, 'uptime' => $uptime, 'stopped' => $stopped, 'restarted' => $restarted];
$event = fn (int $at, bool $restarted = false) => ['at' => $at, 'restarted' => $restarted];
$check('crash: first look', $judge(null, 'running'), [$kept('running'), null]);
$check('crash: still running', $judge($kept('running'), 'running'), [$kept('running'), null]);
$check('crash: running to offline is held', $judge($kept('running'), 'offline'), [$kept('offline', 1000), null]);
$check('crash: running to exited is held', $judge($kept('running'), 'exited'), [$kept('exited', 1000), null]);
$check('crash: not ready a minute later', $judge($kept('offline', 1000), 'offline', false, 1060), [$kept('offline', 1000), null]);
$check('crash: ready once settled', $judge($kept('offline', 1000), 'offline', false, 1000 + CrashWatch::SETTLE), [$kept('offline'), $event(1000)]);
$check('crash: restarted since still counts', $judge($kept('running', 1000), 'running', false, 1120), [$kept('running'), $event(1000)]);
$check('crash: node silent after the stop still counts', $judge($kept('offline', 1000), null, false, 1120), [$kept(null), $event(1000)]);
// Wings restarts a crashed server by itself, often between two checks: the uptime going down gives it away.
$check('crash: uptime keeps growing', $judge($kept('running', null, 60000), 'running', false, 1000, 120000), [$kept('running', null, 120000), null]);
$check('crash: restarted between checks is held', $judge($kept('running', null, 600000), 'running', false, 1000, 20000), [$kept('running', 1000, 20000, true), null]);
$check('crash: restarted and still starting is held', $judge($kept('running', null, 600000), 'starting', false, 1000, 0), [$kept('starting', 1000, 0, true), null]);
$check('crash: restart ready once settled', $judge($kept('running', 1000, 20000, true), 'running', false, 1000 + CrashWatch::SETTLE, 110000), [$kept('running', null, 110000), $event(1000, true)]);
$check('crash: no uptime before, no restart', $judge($kept('running'), 'running', false, 1000, 5000), [$kept('running', null, 5000), null]);
$check('crash: starting to running is no restart', $judge($kept('starting', null, 600000), 'running', false, 1000, 20000), [$kept('running', null, 20000), null]);
$check('crash: stopping is not stopped', $judge($kept('running'), 'stopping'), [$kept('stopping'), null]);
$check('crash: starting to offline is not a crash', $judge($kept('starting'), 'offline'), [$kept('offline'), null]);
$check('crash: offline stays quiet', $judge($kept('offline'), 'offline'), [$kept('offline'), null]);
$check('crash: node silent', $judge($kept('running'), null), [$kept(null), null]);
$check('crash: back from a silent node', $judge($kept(null), 'offline'), [$kept('offline'), null]);
$check('crash: busy', $judge($kept('running'), 'offline', true), [$kept('offline'), null]);
$check('crash: busy drops a held stop', $judge($kept('offline', 1000), 'offline', true, 1120), [$kept('offline'), null]);

// Games: which eggs get starter buttons and idle shutdown, told from the name and tags.
foreach ([
    'Vanilla Minecraft' => 'minecraft', 'Paper' => 'minecraft', 'Purpur' => 'minecraft', 'Forge Minecraft' => 'minecraft',
    'NeoForge' => 'minecraft', 'Fabric' => 'minecraft', 'Rust' => 'rust', 'Rust (Oxide)' => 'rust', "Garry's Mod" => 'source',
    'Counter-Strike 2' => 'source', 'Counter-Strike: Global Offensive' => 'source', 'Team Fortress 2' => 'source',
    'Bedrock' => null, 'Minecraft Bedrock' => null, 'PocketMine-MP' => null, 'Velocity' => null, 'Terraria' => null, 'Trust me' => null,
] as $egg => $kind) {
    $check("game kind of $egg", Games::kind($egg), $kind);
}
$check('game kind from a tag', Games::kind('My Modpack', ['Minecraft']), 'minecraft');
$check('protocols', [Games::protocol('minecraft'), Games::protocol('rust'), Games::protocol('source'), Games::protocol(null)], ['slp', 'a2s', 'a2s', null]);
$check('starter buttons: minecraft', array_column(Games::starterButtons('minecraft'), 'command'), ['save-all', 'list', 'whitelist reload']);
$check('starter buttons: rust', array_column(Games::starterButtons('rust'), 'command'), ['server.save', 'status']);
$check('starter buttons: source', array_column(Games::starterButtons('source'), 'command'), ['status']);
$check('starter buttons: other', Games::starterButtons(null), []);

// Server List Ping: VarInts, the request bytes, and the answer read back whole, in parts and when damaged.
$check('varint 0', MinecraftPing::varInt(0), "\x00");
$check('varint 300', MinecraftPing::varInt(300), "\xAC\x02");
$check('varint -1', MinecraftPing::varInt(-1), "\xFF\xFF\xFF\xFF\x0F");
$offset = 0;
$check('read varint', [MinecraftPing::readVarInt("\xAC\x02\x05", $offset), $offset], [300, 2]);
$offset = 0;
$check('read varint cut off', MinecraftPing::readVarInt("\xAC", $offset), null);
$offset = 0;
$check('read varint too long', MinecraftPing::readVarInt(str_repeat("\xFF", 6), $offset), null);
$check('slp request', bin2hex(MinecraftPing::request('mc.example', 25565)), '1100' . 'ff05' . '0a' . bin2hex('mc.example') . '63dd' . '01' . '0100');
$status = fn (string $json) => MinecraftPing::varInt(strlen(MinecraftPing::varInt(strlen($json)) . $json) + 1) . "\x00" . MinecraftPing::varInt(strlen($json)) . $json;
$answer = $status('{"version":{"name":"1.21.4","protocol":769},"players":{"max":20,"online":3},"description":"hi","favicon":"data:' . str_repeat('x', 300) . '"}');
$check('slp players', MinecraftPing::parse($answer), 3);
$check('slp nobody on', MinecraftPing::parse($status('{"players":{"max":20,"online":0}}')), 0);
$check('slp waits for the rest', MinecraftPing::parse(substr($answer, 0, 100)), null);
$check('slp no players field', MinecraftPing::parse($status('{"description":"hi"}')), null);
$check('slp not json', MinecraftPing::parse($status('nope')), null);
$check('slp wrong packet', MinecraftPing::parse("\x02\x01\x00"), null);
$check('slp nothing', MinecraftPing::parse(''), null);

// A2S_INFO: the request, a challenge sent back, and the info answer with bots left out.
$check('a2s request', SourceQuery::request(), "\xFF\xFF\xFF\xFFTSource Engine Query\x00");
$check('a2s request with challenge', SourceQuery::request("\x01\x02\x03\x04"), "\xFF\xFF\xFF\xFFTSource Engine Query\x00\x01\x02\x03\x04");
$check('a2s challenge', SourceQuery::parse("\xFF\xFF\xFF\xFFA\x01\x02\x03\x04"), ['challenge' => "\x01\x02\x03\x04"]);
$info = fn (int $players, int $bots) => "\xFF\xFF\xFF\xFFI\x11" . "My server\0" . "gm_construct\0" . "garrysmod\0" . "Garry's Mod\0" . "\xA0\x0F" . chr($players) . chr(24) . chr($bots) . "dl\x00\x01";
$check('a2s players', SourceQuery::parse($info(5, 0)), ['players' => 5]);
$check('a2s bots left out', SourceQuery::parse($info(6, 2)), ['players' => 4]);
$check('a2s nobody on', SourceQuery::parse($info(0, 0)), ['players' => 0]);
$check('a2s cut off', SourceQuery::parse(substr($info(5, 0), 0, 30)), null);
$check('a2s short challenge', SourceQuery::parse("\xFF\xFF\xFF\xFFA\x01"), null);
$check('a2s other answer', SourceQuery::parse("\xFF\xFF\xFF\xFFm..."), null);
$check('a2s split packet', SourceQuery::parse("\xFE\xFF\xFF\xFFI..."), null);
$check('a2s bare header', SourceQuery::parse("\xFF\xFF\xFF\xFFI"), null);

// Idle shutdown: empty for the whole wait in a row, a player resets it, a failed query changes nothing.
$check('idle: first empty look', IdleWatch::decide(null, 0, 1000, 600), [1000, false]);
$check('idle: still waiting', IdleWatch::decide(1000, 0, 1540, 600), [1000, false]);
$check('idle: waited long enough', IdleWatch::decide(1000, 0, 1600, 600), [null, true]);
$check('idle: a player resets it', IdleWatch::decide(1000, 2, 1600, 600), [null, false]);
$check('idle: failed query keeps the count', IdleWatch::decide(1000, null, 1600, 600), [1000, false]);
$check('idle: failed query never starts it', IdleWatch::decide(null, null, 1600, 600), [null, false]);
$check('idle: allocation ip', IdleWatch::host('203.0.113.5', 'node.example'), '203.0.113.5');
$check('idle: every address uses the node', IdleWatch::host('0.0.0.0', 'node.example'), 'node.example');

// Schedule templates: which are offered, and their cron fields.
$check('templates: all', array_keys(ScheduleTemplates::available(3, true, true)), ['daily_restart', 'nightly_backup', 'restart_12h']);
$check('templates: no backup slots', array_keys(ScheduleTemplates::available(0, true, true)), ['daily_restart', 'restart_12h']);
$check('templates: no restart permission', array_keys(ScheduleTemplates::available(3, false, true)), ['nightly_backup']);
$check('templates: nothing allowed', ScheduleTemplates::available(3, false, false), []);
$check('templates: backup says how many', ScheduleTemplates::available(5, false, true)['nightly_backup'], 'Backup every night, keep the newest 5');
$cron = fn (string $minute, string $hour) => ['cron_minute' => $minute, 'cron_hour' => $hour, 'cron_day_of_month' => '*', 'cron_month' => '*', 'cron_day_of_week' => '*'];
$check('cron: daily restart', ScheduleTemplates::cron('daily_restart', '04:30'), $cron('30', '4'));
$check('cron: with seconds', ScheduleTemplates::cron('daily_restart', '23:05:00'), $cron('5', '23'));
$check('cron: nightly backup', ScheduleTemplates::cron('nightly_backup', '00:00'), $cron('0', '0'));
$check('cron: every 12 hours', ScheduleTemplates::cron('restart_12h'), $cron('0', '*/12'));
$check('cron: daily needs a time', ScheduleTemplates::cron('daily_restart'), null);
$check('cron: bad time', ScheduleTemplates::cron('daily_restart', '24:00'), null);
$check('cron: unknown template', ScheduleTemplates::cron('weekly', '04:00'), null);

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
