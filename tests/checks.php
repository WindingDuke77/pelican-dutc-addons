<?php

// Checks for DUTC Status's rules: which PINs are allowed, what a server's reading means, when background jobs are up,
// the Minecraft question, colours and domain names.
// Runs against a Pelican install's autoloader, like tests/run.php:
//   php plugins/dutc-status/tests/checks.php /var/www/pelican

use Symfony\Component\Process\PhpProcess;
use WindingDuke77\DutcStatus\Domains;
use WindingDuke77\DutcStatus\Judge;
use WindingDuke77\DutcStatus\Maintenance;
use WindingDuke77\DutcStatus\Pin;
use WindingDuke77\DutcStatus\Probes;
use WindingDuke77\DutcStatus\Theme;

$panel = rtrim($argv[1] ?? '/var/www/pelican', '/');
$loader = require "$panel/vendor/autoload.php";
$loader->setPsr4('WindingDuke77\\DutcStatus\\', __DIR__ . '/../src/');

$failed = 0;
$check = function (string $name, mixed $actual, mixed $expected) use (&$failed): void {
    if ($actual !== $expected) {
        $failed++;
        echo "FAIL $name\n  expected " . var_export($expected, true) . "\n  got      " . var_export($actual, true) . "\n";
    }
};

foreach (['482913', '739204118', '100200300400'] as $pin) {
    $check("PIN $pin", Pin::error($pin), null);
}
foreach (['', '12345', '1234567890123', '48291a', '482 913', "482913\n", '111111', '000000000000', '123456', '345678', '987654', '765432', '٤٨٢٩١٣'] as $pin) {
    $check('PIN refuses ' . json_encode($pin), is_string(Pin::error($pin)), true);
}

$running = fn (int $minutes = 60) => ['state' => 'running', 'utilization' => ['uptime' => $minutes * 60000]];
foreach ([
    'runs' => [$running(), null, false, 'up'],
    'runs and answers' => [$running(), true, false, 'up'],
    'runs but does not answer' => [$running(), false, false, 'down'],
    'has just started' => [$running(2), false, false, 'starting'],
    'is starting' => [['state' => 'starting'], null, true, 'starting'],
    'was turned off' => [['state' => 'offline'], null, false, 'off'],
    'should always be on' => [['state' => 'offline'], null, true, 'down'],
    'is suspended' => [['state' => 'offline', 'is_suspended' => true], null, true, 'off'],
    'node does not answer' => [null, null, true, 'unknown'],
    'node does not answer, the game does' => [null, true, true, 'up'],
    'neither answers' => [null, false, true, 'unknown'],
] as $name => [$wings, $answered, $always, $expected]) {
    $check("server $name", Judge::server($wings, $answered, $always), $expected);
}

// Background jobs, mostly on a panel that has run for a day: [$beat, $busy, $first, expected].
$now = 1_000_000;
foreach ([
    'beat 1 minute ago' => [$now - 60, null, $now - 86400, 'up'],
    'beat 11 minutes ago, idle' => [$now - 660, null, $now - 86400, 'down'],
    'beat 11 minutes ago, a job started an hour ago' => [$now - 660, $now - 3600, $now - 86400, 'up'],
    'beat 3 hours ago, a job started 2 hours ago' => [$now - 10800, $now - 7200, $now - 86400, 'down'],
    'never a beat, idle' => [null, null, $now - 86400, 'down'],
    'never a beat, a long job' => [null, $now - 1800, $now - 86400, 'up'],
    'a new install' => [null, null, $now - 120, 'unknown'],
] as $name => [$beat, $busy, $first, $expected]) {
    $check("jobs $name", Judge::jobs($now, $beat, $busy, $first), $expected);
}

// A server's maintenance: [ends, expected] at $now. No end time lasts until someone ends it.
foreach ([
    'no end time' => [null, true],
    'ends in a minute' => [$now + 60, true],
    'ends now' => [$now, false],
    'ended a minute ago' => [$now - 60, false],
] as $name => [$ends, $expected]) {
    $check("maintenance $name", Maintenance::activeAt($ends, $now), $expected);
}
// What a row shows: maintenance wins over any reading, and without it the reading stands.
foreach (['up', 'down', 'off', 'starting', 'unknown'] as $read) {
    $check("$read in maintenance", Judge::shown($read, true), 'maintenance');
    $check("$read without maintenance", Judge::shown($read, false), $read);
}

$check('a colour', Theme::colour('#12ABef'), '#12abef');
foreach (['#123456;}x', '#12345', 'red', "#123456\n", null] as $colour) {
    $check('colour refuses ' . json_encode($colour), Theme::colour($colour), null);
}
$check('a domain', Domains::normalise(' Status.Example.COM. '), 'status.example.com');
foreach (['a..b', 'localhost', '-a.example.com', 'a.example.com/x', 'a.123', "a.example.com\n.x", ''] as $domain) {
    $check('domain refuses ' . json_encode($domain), Domains::normalise($domain), null);
}

// A pretend Minecraft server in a second process, so both sides can wait for each other.
$ask = function (string $answer): mixed {
    $process = new PhpProcess('<?php $s = stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s, false), PHP_EOL; flush();'
        . ' $c = stream_socket_accept($s, 10); fread($c, 200); $body = base64_decode("' . base64_encode($answer) . '");'
        . ' $n = function ($v) { $o = ""; do { $b = $v & 127; $v >>= 7; $o .= chr($b | ($v ? 128 : 0)); } while ($v); return $o; };'
        . ' $p = $n(0) . $n(strlen($body)) . $body; $p = $n(strlen($p)) . $p;'
        . ' while ($p !== "") { $p = substr($p, stream_socket_sendto($c, $p)); } fclose($c);');
    $process->start();
    $process->waitUntil(fn ($type, $output) => str_contains($output, PHP_EOL));
    $port = (int) substr(strrchr(trim($process->getOutput()), ':'), 1);
    try {
        return Probes::minecraft('127.0.0.1', $port);
    } catch (Throwable) {
        return 'failed';
    } finally {
        $process->stop(0);
    }
};
$check('only the counts are kept', $ask('{"description":"hi","players":{"online":3,"max":20,"sample":[{"name":"SecretPlayer"}]}}'), ['players' => 3, 'max' => 20]);
$check('a long answer', $ask('{"players":{"online":1,"max":5},"favicon":"' . str_repeat('x', 90000) . '"}'), ['players' => 1, 'max' => 5]);
$check('no counts', $ask('{"players":[]}'), ['players' => 0, 'max' => 0]);
$check('nonsense', $ask('not json'), 'failed');
// A server anyone can run must not hold up the other checks by answering one byte at a time: five seconds in all.
$slow = new PhpProcess('<?php $s = stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s, false), PHP_EOL; flush();'
    . ' $c = stream_socket_accept($s, 10); fread($c, 200);'
    . ' $n = function ($v) { $o = ""; do { $b = $v & 127; $v >>= 7; $o .= chr($b | ($v ? 128 : 0)); } while ($v); return $o; };'
    . ' stream_socket_sendto($c, $n(8003) . $n(0) . $n(8000)); for ($i = 0; $i < 60; $i++) { stream_socket_sendto($c, " "); usleep(300000); }');
$slow->start();
$slow->waitUntil(fn ($type, $output) => str_contains($output, PHP_EOL));
$started = microtime(true);
try {
    Probes::minecraft('127.0.0.1', (int) substr(strrchr(trim($slow->getOutput()), ':'), 1));
    $check('a slow server fails', 'answered', 'failed');
} catch (Throwable) {
    $check('a slow server is given five seconds', microtime(true) - $started < 6.5, true);
} finally {
    $slow->stop(0);
}
$check('a closed port has no certificate', Probes::certificateDays('127.0.0.1', 1), null);

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
