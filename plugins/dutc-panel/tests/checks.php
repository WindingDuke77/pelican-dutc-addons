<?php

// Checks for sign-in protection. Runs against a Pelican install's autoloader with this plugin's code:
//   php plugins/dutc-panel/tests/checks.php /var/www/pelican

use WindingDuke77\DutcPanel\Auth\LoginGuard;

$panel = rtrim($argv[1] ?? '/var/www/pelican', '/');
$loader = require "$panel/vendor/autoload.php";
$loader->setPsr4('WindingDuke77\\DutcPanel\\', __DIR__ . '/../src/');

$failed = 0;
$check = function (string $name, mixed $actual, mixed $expected) use (&$failed): void {
    if ($actual !== $expected) {
        $failed++;
        echo "FAIL $name\n  expected " . var_export($expected, true) . "\n  got      " . var_export($actual, true) . "\n";
    }
};

// Devices: browser and system only, so a browser update is the same device.
$check('chrome windows', LoginGuard::device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'), 'Chrome on Windows');
$check('edge windows', LoginGuard::device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36 Edg/141.0.0.0'), 'Edge on Windows');
$check('firefox linux', LoginGuard::device('Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0'), 'Firefox on Linux');
$check('safari iphone', LoginGuard::device('Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1'), 'Safari on iOS');
$check('chrome android', LoginGuard::device('Mozilla/5.0 (Linux; Android 15; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36'), 'Chrome on Android');
$check('safari mac', LoginGuard::device('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Safari/605.1.15'), 'Safari on macOS');
$check('nothing', LoginGuard::device(''), 'an unknown browser on an unknown system');

// New device: only when there is something to compare with.
$check('first sign-in', LoginGuard::isNewDevice([], 'Chrome on Windows'), false);
$check('seen before', LoginGuard::isNewDevice(['Firefox on Linux', 'Chrome on Windows'], 'Chrome on Windows'), false);
$check('new', LoginGuard::isNewDevice(['Chrome on Windows'], 'Safari on iOS'), true);

// Email values: plain text, so a server name cannot become a link, an image or markup.
use WindingDuke77\DutcPanel\Mail\TemplateRenderer;
$check('escape link', TemplateRenderer::escape('[Verify](https://evil.example)'), '\[Verify\]\(https://evil.example\)');
$check('escape image and emphasis', TemplateRenderer::escape('!*_`\\'), '\!\*\_\`\\\\');
$check('escape html', TemplateRenderer::escape('<b>x</b>'), '&lt;b&gt;x&lt;/b&gt;');
$check('plain name unchanged', TemplateRenderer::escape('My Server 2'), 'My Server 2');

// 2FA rules: ours covers a group only when Pelican's own setting does not (0 none, 1 admins, 2 everyone).
use WindingDuke77\DutcPanel\Auth\TwoFactorRule;
$check('rule off', TwoFactorRule::applies('off', 0, true), false);
$check('admins rule, admin', TwoFactorRule::applies('admins', 0, true), true);
$check('admins rule, user', TwoFactorRule::applies('admins', 0, false), false);
$check('everyone rule, user', TwoFactorRule::applies('everyone', 0, false), true);
$check('Pelican covers admins', TwoFactorRule::applies('everyone', 1, true), false);
$check('Pelican covers admins, user still ours', TwoFactorRule::applies('everyone', 1, false), true);
$check('Pelican covers everyone', TwoFactorRule::applies('everyone', 2, false), false);
$check('Pelican covers everyone, admin', TwoFactorRule::applies('admins', 2, true), false);
$check('Pelican unknown value means everyone', TwoFactorRule::applies('everyone', 3, false), false);

// Days left: a part day counts as a whole one, and never below 0.
$day = 86400;
$check('days at start', TwoFactorRule::daysLeft(1000, 14, 1000), 14);
$check('days after an hour', TwoFactorRule::daysLeft(1000, 14, 1000 + 3600), 14);
$check('days after one day', TwoFactorRule::daysLeft(1000, 14, 1000 + $day), 13);
$check('days last hour', TwoFactorRule::daysLeft(1000, 14, 1000 + 14 * $day - 3600), 1);
$check('days at the end', TwoFactorRule::daysLeft(1000, 14, 1000 + 14 * $day), 0);
$check('days long after', TwoFactorRule::daysLeft(1000, 14, 1000 + 30 * $day), 0);

// Reminders: 7 then 1, each once; a late or short period skips to the one that fits.
$check('no reminder early', TwoFactorRule::reminderDue(8, null), null);
$check('7 day reminder', TwoFactorRule::reminderDue(7, null), 7);
$check('7 day reminder late', TwoFactorRule::reminderDue(5, null), 7);
$check('7 day reminder once', TwoFactorRule::reminderDue(6, 7), null);
$check('1 day reminder', TwoFactorRule::reminderDue(1, 7), 1);
$check('1 day reminder without the 7', TwoFactorRule::reminderDue(1, null), 1);
$check('1 day reminder once', TwoFactorRule::reminderDue(1, 1), null);
$check('no reminder once over', TwoFactorRule::reminderDue(0, null), null);

echo $failed ?"$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
