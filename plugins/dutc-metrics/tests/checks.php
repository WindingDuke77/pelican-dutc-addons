<?php

// Checks for the roll-up and headroom maths. Runs against a Pelican install's autoloader with this plugin's code:
//   php plugins/dutc-metrics/tests/checks.php /var/www/pelican

use WindingDuke77\DutcMetrics\Fleet;
use WindingDuke77\DutcMetrics\Rollup;

$panel = rtrim($argv[1] ?? '/var/www/pelican', '/');
$loader = require "$panel/vendor/autoload.php";
$loader->setPsr4('WindingDuke77\\DutcMetrics\\', __DIR__ . '/../src/');

$failed = 0;
$check = function (string $name, mixed $actual, mixed $expected) use (&$failed): void {
    if ($actual !== $expected) {
        $failed++;
        echo "FAIL $name\n  expected " . var_export($expected, true) . "\n  got      " . var_export($actual, true) . "\n";
    }
};

// Buckets start on whole steps.
$check('bucket minute', Rollup::bucket(1764500125, 60), 1764500100);
$check('bucket hour', Rollup::bucket(1764503999, 3600), 1764500400);

// Ranges: unknown values fall back to 24 hours.
$check('range 7d', Rollup::seconds('7d'), 604800);
$check('range unknown', Rollup::seconds('1y'), 86400);
$check('range null', Rollup::seconds(null), 86400);

// The finest step kept for the whole range, without too many points.
$keep = [3600 => 2160, 60 => 24, 300 => 168];
$check('1h uses minutes', Rollup::stepFor(3600, $keep), 60);
$check('24h uses 5 minutes', Rollup::stepFor(86400, $keep), 300);
$check('7d uses hours', Rollup::stepFor(604800, $keep), 3600);
$check('30d uses hours', Rollup::stepFor(2592000, $keep), 3600);
$check('minutes kept 12h: 24h still 5 minutes', Rollup::stepFor(86400, [60 => 12, 300 => 168, 3600 => 2160]), 300);
$check('5 minutes kept 1 day: 7d uses hours', Rollup::stepFor(604800, [60 => 24, 300 => 24, 3600 => 2160]), 3600);
$check('longer than anything kept: coarsest', Rollup::stepFor(400 * 86400, $keep), 3600);

// Merging readings into a bucket: averages, peaks, latest disk, summed traffic.
$first = Rollup::merge(null, ['cpu' => 50.0, 'memory' => 1000, 'disk' => 7, 'rx' => 10, 'tx' => 20]);
$check('first reading', $first, ['samples' => 1, 'cpu' => 50.0, 'cpu_max' => 50.0, 'memory' => 1000, 'memory_max' => 1000, 'disk' => 7, 'rx' => 10, 'tx' => 20]);
$second = Rollup::merge($first, ['cpu' => 150.0, 'memory' => 3000, 'disk' => 9, 'rx' => 5, 'tx' => 0]);
$check('second reading', $second, ['samples' => 2, 'cpu' => 100.0, 'cpu_max' => 150.0, 'memory' => 2000, 'memory_max' => 3000, 'disk' => 9, 'rx' => 15, 'tx' => 20]);
$third = Rollup::merge($second, ['cpu' => 10.0, 'memory' => 2000, 'disk' => 9, 'rx' => 0, 'tx' => 0]);
$check('third reading keeps the peak', [$third['cpu'], $third['cpu_max'], $third['memory_max'], $third['samples']], [70.0, 150.0, 3000, 3]);
// Rows read back from the database come as strings on MySQL and PostgreSQL.
$fromDb = Rollup::merge(['samples' => '1', 'cpu' => '50', 'cpu_max' => '50', 'memory' => '1000', 'memory_max' => '1000', 'disk' => '7', 'rx' => '10', 'tx' => '20'], ['cpu' => 150.0, 'memory' => 3000, 'disk' => 9, 'rx' => 5, 'tx' => 0]);
$check('merge rows read as strings', $fromDb, $second);

// Traffic counters: bytes since last time; a restart counts from zero again.
$check('no earlier counter', Rollup::delta(null, 500), 0);
$check('counter grew', Rollup::delta(100, 500), 400);
$check('counter reset by a restart', Rollup::delta(500, 120), 120);

// Node limits with over-allocation; Pelican treats size 0 and over-allocation -1 as unlimited.
$check('limit with 50% over-allocation', Rollup::limit(18432, 50), 27648.0);
$check('limit without over-allocation', Rollup::limit(800, 0), 800.0);
$check('size 0 is unlimited', Rollup::limit(0, 0), INF);
$check('over-allocation -1 is unlimited', Rollup::limit(800, -1), INF);
$check('unlimited stays unlimited when added up', Rollup::limit(800, 0) + Rollup::limit(0, 0), INF);

// Peaks are the highest combined bucket of a group, not each server's own peak added up.
$rows = [
    ['bucket' => 0, 'node_id' => 1, 'egg_id' => 1, 'cpu' => 10.0, 'memory' => 100],
    ['bucket' => 0, 'node_id' => 1, 'egg_id' => 2, 'cpu' => 20.0, 'memory' => 50],
    ['bucket' => '60', 'node_id' => 1, 'egg_id' => 1, 'cpu' => '25', 'memory' => '10'],
    ['bucket' => 60, 'node_id' => 2, 'egg_id' => 2, 'cpu' => 5.0, 'memory' => 400],
];
$check('peaks by node', Rollup::peaks($rows, fn (array $r) => ['node-' . $r['node_id'] => 'n']), ['node-1' => ['cpu' => 30.0, 'memory' => 150], 'node-2' => ['cpu' => 5.0, 'memory' => 400]]);
$check('peaks by egg', Rollup::peaks($rows, fn (array $r) => ['egg-' . $r['egg_id'] => 'e']), ['egg-1' => ['cpu' => 25.0, 'memory' => 100], 'egg-2' => ['cpu' => 20.0, 'memory' => 400]]);
$check('peaks of the fleet', Rollup::peaks($rows, fn () => ['fleet' => 'Fleet']), ['fleet' => ['cpu' => 30.0, 'memory' => 410]]);
$check('a row in no group', Rollup::peaks($rows, fn () => []), []);

// Chart units: the one convert_bytes_to_readable would pick for the largest value.
$check('unit of nothing', Fleet::unit(0, true), [1, 'Bytes']);
$check('unit just under a KiB', Fleet::unit(1023, true), [1, 'Bytes']);
$check('unit of a KiB', Fleet::unit(1024, true), [1024, 'KiB']);
$check('unit of exactly a GiB', Fleet::unit(1073741824, true), [1073741824, 'GiB']);
$check('unit of 1.5 GB, decimal', Fleet::unit(1.5e9, false), [1000000000, 'GB']);
$check('unit past the last name', Fleet::unit(1e20, false), [1000 ** 5, 'PB']);

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
