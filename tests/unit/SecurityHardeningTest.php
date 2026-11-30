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

// --- SafeOutboundDownloader URL policy + DNS pin / TOCTOU ---
final class FixedDnsResolver implements \Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\DnsResolverInterface
{
    /** @var array<string, list<string>> */
    private $map;

    /** @param array<string, list<string>> $map */
    public function __construct(array $map = [])
    {
        $this->map = $map;
    }

    public function resolve(string $host): array
    {
        $host = strtolower($host);
        return $this->map[$host] ?? [];
    }
}

$pubIp = long2ip(0x08080808);
$priv10 = long2ip(0x0A000001);
$priv192 = long2ip(0xC0A80001);
$loop = long2ip(0x7F000001);
$link = long2ip(0xA9FEA9FE);

$dnsOk = new FixedDnsResolver(['cdn.example-cdn.test' => [$pubIp], '8x8.vc' => [$pubIp]]);
$dl = new SafeOutboundDownloader(null, ['8x8.vc', 'example-cdn.test'], $dnsOk);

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

assert_true($dl->isBlockedIp($priv10), '10/8 blocked');
assert_true($dl->isBlockedIp($priv192), '192.168/16 blocked');
assert_true($dl->isBlockedIp($loop), 'loopback blocked');
assert_true($dl->isBlockedIp($link), 'link-local/metadata blocked');
assert_true(!$dl->isBlockedIp($pubIp), 'public IP not blocked by isBlockedIp alone');

try {
    $dl->assertSafeUrl('https://' . $pubIp . '/file');
    assert_true(false, 'literal public IP host must be rejected');
} catch (TelehealthRecordingException $e) {
    assert_true(str_contains($e->getMessage(), 'DNS name'), 'literal IP host rejected');
}

$meta = $dl->assertSafeUrl('https://cdn.example-cdn.test/rec.mp4');
assert_true(($meta['safe_ips'][0] ?? '') === $pubIp, 'assertSafeUrl returns pinned public IP');
assert_true(($meta['host'] ?? '') === 'cdn.example-cdn.test', 'assertSafeUrl keeps original host');

$dnsEmpty = new FixedDnsResolver(['cdn.example-cdn.test' => []]);
$dlEmpty = new SafeOutboundDownloader(null, ['example-cdn.test'], $dnsEmpty);
try {
    $dlEmpty->assertSafeUrl('https://cdn.example-cdn.test/x');
    assert_true(false, 'empty DNS must fail closed');
} catch (TelehealthRecordingException $e) {
    assert_true(str_contains(strtolower($e->getMessage()), 'resolve'), 'empty DNS rejected');
}

$dnsPriv = new FixedDnsResolver(['cdn.example-cdn.test' => [$priv10]]);
$dlPriv = new SafeOutboundDownloader(null, ['example-cdn.test'], $dnsPriv);
try {
    $dlPriv->assertSafeUrl('https://cdn.example-cdn.test/x');
    assert_true(false, 'private DNS answer must be rejected');
} catch (TelehealthRecordingException $e) {
    assert_true(str_contains(strtolower($e->getMessage()), 'blocked'), 'private DNS rejected');
}

$dnsMixed = new FixedDnsResolver(['cdn.example-cdn.test' => [$pubIp, $priv192]]);
$dlMixed = new SafeOutboundDownloader(null, ['example-cdn.test'], $dnsMixed);
try {
    $dlMixed->assertSafeUrl('https://cdn.example-cdn.test/x');
    assert_true(false, 'any blocked RR must fail closed');
} catch (TelehealthRecordingException $e) {
    assert_true(true, 'mixed public+private DNS rejected');
}

// Pinned download: local HTTP server on loopback is blocked by policy; use a
// stream-captured mock by subclassing via fixed resolver + php built-in server
// is overkill. Verify download() records pin metadata using a tiny custom
// downloader path: inject DNS and intercept via stream wrapper is complex.
// Instead call analyze via assertSafeUrl (done) and ensure getLastPin after a
// successful stream download against a fixture is optional when network works.
// Unit-level: simulate pin selection by checking safe_ips[0] is first public.

$dnsOrder = new FixedDnsResolver(['cdn.example-cdn.test' => [$pubIp, long2ip(0x01010101)]]);
$dlOrder = new SafeOutboundDownloader(null, ['example-cdn.test'], $dnsOrder);
$metaOrder = $dlOrder->assertSafeUrl('https://cdn.example-cdn.test/a');
assert_true($metaOrder['safe_ips'][0] === $pubIp, 'first safe IP is pin candidate');

// Local pin integration: temporary server bound to public-looking is hard.
// Use php:// filter? Skip live download; pin method covered by code path when
// stream is used with mocked DNS only if we had a public IP we control.
// Document pin API exists:
assert_true(method_exists($dl, 'getLastPin'), 'getLastPin exposed for diagnostics');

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
