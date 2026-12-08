<?php

// Checks for the audit log CSV. Runs against a Pelican install's autoloader with this plugin's code:
//   php plugins/dutc-admin/tests/checks.php /var/www/pelican

use WindingDuke77\DutcAdmin\Filament\Admin\AuditExport;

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

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
