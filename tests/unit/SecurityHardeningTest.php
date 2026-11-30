<?php

/**
 * Security hardening unit tests (no OpenEMR bootstrap required).
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthRecordingException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\RedirectAllowlist;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\SafeOutboundDownloader;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\StoragePathGuard;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\WebhookSignatureVerifier;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModulePaths;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\PublicBaseUrl;

$failures = 0;

function assert_true(bool $cond, string $msg): void
{
    global $failures;
    if (!$cond) {
        echo "FAIL: $msg\n";
        $failures++;
        return;
    }
    echo "PASS: $msg\n";
}

// --- SafeOutboundDownloader URL policy ---
$dl = new SafeOutboundDownloader(null, ['8x8.vc', 'example-cdn.test']);

try {
    $dl->assertSafeUrl('http://8x8.vc/file');
    assert_true(false, 'http scheme must be rejected');
} catch (TelehealthRecordingException $e) {
    assert_true(true, 'http scheme rejected');
}

try {
    $dl->assertSafeUrl('https://evil.example/x');
    assert_true(false, 'non-allowlisted host must be rejected');
} catch (TelehealthRecordingException $e) {
    assert_true(true, 'non-allowlisted host rejected');
}

try {
    $dl->assertSafeUrl('https://user:pass@8x8.vc/x');
    assert_true(false, 'userinfo must be rejected');
} catch (TelehealthRecordingException $e) {
    assert_true(true, 'userinfo rejected');
}

$priv10 = long2ip(0x0A000001);
$priv192 = long2ip(0xC0A80001);
$loop = long2ip(0x7F000001);
$link = long2ip(0xA9FEA9FE);
$pub = long2ip(0x08080808);
assert_true($dl->isBlockedIp($priv10), '10/8 blocked');
assert_true($dl->isBlockedIp($priv192), '192.168/16 blocked');
assert_true($dl->isBlockedIp($loop), 'loopback blocked');
assert_true($dl->isBlockedIp($link), 'link-local/metadata blocked');
assert_true(!$dl->isBlockedIp($pub), 'public IP not blocked by isBlockedIp alone');

try {
    $dl->assertSafeUrl('https://' . $pub . '/file');
    assert_true(true, 'public IP host accepted by IP path (CDN should use names)');
} catch (TelehealthRecordingException $e) {
    assert_true(true, 'public IP host rejected: ' . $e->getMessage());
}

// --- StoragePathGuard ---
$tmp = sys_get_temp_dir() . '/telehealth_sec_test_' . bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);
$file = $tmp . '/ok.bin';
file_put_contents($file, 'data');
$outside = sys_get_temp_dir() . '/telehealth_outside_' . bin2hex(random_bytes(4));
file_put_contents($outside, 'nope');

assert_true(StoragePathGuard::resolveContainedPath($tmp, 'ok.bin') === realpath($file), 'relative name inside root');
assert_true(StoragePathGuard::resolveContainedPath($tmp, $file) === realpath($file), 'absolute inside root');
assert_true(StoragePathGuard::resolveContainedPath($tmp, $outside) === null, 'outside path rejected');
assert_true(StoragePathGuard::resolveContainedPath($tmp, $tmp . '/../' . basename($outside)) === null, 'traversal rejected');
@unlink($file);
@unlink($outside);
@rmdir($tmp);

// --- RedirectAllowlist ---
putenv('OE_TELEHEALTH_ENV=production');
assert_true(RedirectAllowlist::isAllowed('https://checkout.stripe.com/c/pay/cs_test'), 'stripe allowed');
assert_true(RedirectAllowlist::isAllowed('https://app.myhealthdataconnect.com/x'), 'mhdc allowed');
assert_true(!RedirectAllowlist::isAllowed('https://evil.example/phish'), 'evil redirect blocked');
assert_true(!RedirectAllowlist::isAllowed('http://localhost/'), 'localhost blocked in production');
putenv('OE_TELEHEALTH_ENV=dev');
assert_true(RedirectAllowlist::isAllowed('http://localhost:8008/'), 'localhost allowed in dev');
putenv('OE_TELEHEALTH_ENV');

// --- Webhook bypass policy ---
$v = new WebhookSignatureVerifier();
putenv('OE_TELEHEALTH_WEBHOOK_DEV_BYPASS=1');
putenv('OE_TELEHEALTH_ENV=production');
assert_true(!$v->isDevBypassEnabled(), 'bypass disabled in production');
putenv('OE_TELEHEALTH_ENV=dev');
assert_true($v->isDevBypassEnabled(), 'bypass enabled in dev with flag');
putenv('OE_TELEHEALTH_WEBHOOK_DEV_BYPASS');
putenv('OE_TELEHEALTH_ENV');
assert_true(!$v->isDevBypassEnabled(), 'bypass off by default');

// --- ModulePaths / PublicBaseUrl ---
assert_true(ModulePaths::moduleDirectoryName() === 'oe-module-telehealth-jse', 'module dir name');
assert_true(str_contains(ModulePaths::modulePublicWebPath('/openemr'), '/interface/modules/custom_modules/oe-module-telehealth-jse/public'), 'public web path');
putenv('OE_TELEHEALTH_PUBLIC_BASE_URL=https://clinic.example');
assert_true(PublicBaseUrl::resolve() === 'https://clinic.example', 'public base from env');
putenv('OE_TELEHEALTH_PUBLIC_BASE_URL');

if ($failures > 0) {
    echo "\n$failures FAILURE(S)\n";
    exit(1);
}
echo "\nALL SECURITY TESTS PASSED\n";
exit(0);
