<?php

// Checks for DUTC Network's rules: which domains, addresses and headers get through, the JSON Caddy is sent, and the
// TCP probe. Runs against a Pelican install's autoloader, like tests/run.php:
//   php plugins/dutc-network/tests/checks.php /var/www/pelican

use WindingDuke77\DutcNetwork\Models\CustomDomain;
use WindingDuke77\DutcNetwork\Models\Gateway;
use WindingDuke77\DutcNetwork\Services\Caddy;
use WindingDuke77\DutcNetwork\Services\Ports;

$panel = rtrim($argv[1] ?? '/var/www/pelican', '/');
$loader = require "$panel/vendor/autoload.php";
$loader->setPsr4('WindingDuke77\\DutcNetwork\\', __DIR__ . '/../src/');

$failed = 0;
$check = function (string $name, mixed $actual, mixed $expected) use (&$failed): void {
    if ($actual !== $expected) {
        $failed++;
        echo "FAIL $name\n  expected " . var_export($expected, true) . "\n  got      " . var_export($actual, true) . "\n";
    }
};

// Domains: full hostnames only, stored lower case without the trailing dot.
$label63 = str_repeat('a', 63);
foreach ([
    'Play.Example.COM' => 'play.example.com',
    'example.com.' => 'example.com',
    ' map.example.co.uk ' => 'map.example.co.uk',
    'xn--bcher-kva.example' => 'xn--bcher-kva.example',
    'a-b.c-d.io' => 'a-b.c-d.io',
    "$label63.com" => "$label63.com",
    '1.example.com' => '1.example.com',
] as $input => $expected) {
    $check("domain $input", CustomDomain::normalise($input), $expected);
}
foreach ([
    '', '.', 'localhost', 'example', '1.2.3.4', '-a.com', 'a-.com', 'a..com', '.a.com', 'a.com..', '*.example.com',
    'exa mple.com', 'example.com:80', 'http://example.com', 'example.com/x', 'a_b.com', "a$label63.com", 'example.123',
    'example.-com', "a.com\nb.com", str_repeat("$label63.", 4) . 'com', 'bücher.example', null,
] as $bad) {
    $check('domain refuses ' . json_encode($bad), CustomDomain::normalise($bad), null);
}
$check('domain 253 long', CustomDomain::normalise($d = str_repeat("$label63.", 3) . str_repeat('b', 61)), strlen($d) === 253 ? $d : 'wrong test');

// Gateway addresses, admin API addresses and the optional header.
foreach (['gw1.example.com', '203.0.113.5', '2001:db8::1', '10.0.0.5'] as $ok) {
    $check("gateway address $ok", Gateway::validAddress($ok), true);
}
foreach (['0.0.0.0', '::', '0:0::0', 'gw', 'http://gw.example.com', 'gw.example.com:443', ''] as $bad) {
    $check('gateway address refuses ' . json_encode($bad), Gateway::validAddress($bad), false);
}
foreach (['http://10.0.0.5:2019', 'https://caddy.internal.example/admin', 'http://[::1]:2019'] as $ok) {
    $check("admin url $ok", Gateway::validAdminUrl($ok), true);
}
foreach (['10.0.0.5:2019', 'ftp://x.example', 'http://user:pw@x.example', 'http://user@x.example', 'http://x.example/?a=1', 'http://x.example/#a', 'http:///x', 'javascript:alert(1)'] as $bad) {
    $check('admin url refuses ' . json_encode($bad), Gateway::validAdminUrl($bad), false);
}
foreach (['Authorization: Bearer abc', 'X-Token:abc', 'Authorization: Basic dXNlcjpwYXNz'] as $ok) {
    $check("header $ok", Gateway::validHeader($ok), true);
}
foreach (['Authorization', 'Authorization:', 'Authorization:   ', ': x', 'Bad Name: x', "A: b\r\nX-Other: y", "A: b\n", 'A:b c' . "\r"] as $bad) {
    $check('header refuses ' . json_encode($bad), Gateway::validHeader($bad), false);
}

// The DNS record customers are told to create.
$check('record A', Gateway::dnsRecord('203.0.113.5'), ['type' => 'A', 'value' => '203.0.113.5']);
$check('record AAAA', Gateway::dnsRecord('2001:db8::1'), ['type' => 'AAAA', 'value' => '2001:db8::1']);
$check('record CNAME', Gateway::dnsRecord('gw1.example.com'), ['type' => 'CNAME', 'value' => 'gw1.example.com']);

// Addresses Caddy dials and the probe connects to (https://caddyserver.com/docs/conventions#network-addresses).
$check('address v4', Ports::address('10.0.0.2', 25565), '10.0.0.2:25565');
$check('address v6', Ports::address('2001:db8::1', 8123), '[2001:db8::1]:8123');
$check('address name', Ports::address('node1.example.com', 2022), 'node1.example.com:2022');

// Caddy's JSON for apps.http.servers.dutc: one route per domain with a host matcher, sorted by name.
$route = fn (string $host, string $dial) => [
    'match' => [['host' => [$host]]],
    'handle' => [['handler' => 'reverse_proxy', 'upstreams' => [['dial' => $dial]]]],
    'terminal' => true,
];
$check('caddy server', Caddy::server(['map.example.com' => '10.0.0.2:8123', 'a.example.org' => '[2001:db8::1]:80']), [
    'listen' => [':443'],
    'routes' => [$route('a.example.org', '[2001:db8::1]:80'), $route('map.example.com', '10.0.0.2:8123')],
]);
$check('caddy empty server is a JSON list of routes', json_encode(Caddy::server([])), '{"listen":[":443"],"routes":[]}');
$check('caddy route json', json_encode(Caddy::server(['m.example.com' => '10.0.0.2:8123'])['routes'][0], JSON_UNESCAPED_SLASHES),
    '{"match":[{"host":["m.example.com"]}],"handle":[{"handler":"reverse_proxy","upstreams":[{"dial":"10.0.0.2:8123"}]}],"terminal":true}');

// TCP probe: a listening port is open, a free one is not, and keys come back unchanged.
$listener = stream_socket_server('tcp://127.0.0.1:0');
$openPort = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
$spare = stream_socket_server('tcp://127.0.0.1:0');
$closedPort = (int) substr(strrchr(stream_socket_get_name($spare, false), ':'), 1);
fclose($spare);
$started = microtime(true);
$check('probe', Ports::openTcp(['up' => "127.0.0.1:$openPort", 'down' => "127.0.0.1:$closedPort", 'bad' => 'no-such-host.invalid:80'], 1.0), ['up' => true, 'down' => false, 'bad' => false]);
$check('probe stays within its timeout', microtime(true) - $started < 3, true);
fclose($listener);

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
