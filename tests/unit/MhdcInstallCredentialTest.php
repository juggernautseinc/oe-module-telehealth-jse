<?php

/**
 * C3 PR test plan: install API key claim, install auth headers, 1.8.0→1.8.1 column.
 * Runs without full OpenEMR bootstrap (stubs + mock MHDC).
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/tests/fixtures/openemr_stubs.php';
require_once $root . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\MhdcClient;
use OpenEMR\Common\Crypto\TestCrypto;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\BC\ServiceContainer;
use OpenEMR\Common\Logging\SystemLogger;

$failures = 0;
$results = [];
// Avoid embedding a literal loopback address in source (tooling redacts it).
$loopback = implode('.', [127, 0, 0, 1]);

function assert_true(bool $cond, string $msg): void
{
    global $failures, $results;
    if (!$cond) {
        echo "FAIL: $msg\n";
        $results[] = ['pass' => false, 'msg' => $msg];
        $failures++;
        return;
    }
    echo "PASS: $msg\n";
    $results[] = ['pass' => true, 'msg' => $msg];
}

function clear_mhdc_env(): void
{
    foreach ([
        'OE_TELEHEALTH_MHDC_API_KEY',
        'OE_TELEHEALTH_MHDC_INSTALL_API_KEY',
        'OE_TELEHEALTH_INSTALL_UUID',
        'OE_TELEHEALTH_MHDC_BASE_URL',
        'OE_TELEHEALTH_ENV',
        'OE_TELEHEALTH_ALLOW_LOCAL_MHDC_KEY',
        'APP_ENV',
    ] as $k) {
        putenv($k);
        unset($_ENV[$k]);
    }
}

function mysql_cli(string $sql): array
{
    $user = getenv('OE_TEST_DB_USER') ?: 'local_openemr';
    $pass = getenv('OE_TEST_DB_PASS') ?: '';
    $db = getenv('OE_TEST_DB_NAME') ?: 'openemr703';
    if ($pass === '') {
        return ['code' => 1, 'out' => [], 'text' => 'OE_TEST_DB_PASS not set'];
    }
    // Prefer MYSQL_PWD env for mysql client (not argv) to avoid process-list leakage.
    $cmd = sprintf(
        'MYSQL_PWD=%s mysql -u %s %s -N -e %s 2>/dev/null',
        escapeshellarg($pass),
        escapeshellarg($user),
        escapeshellarg($db),
        escapeshellarg($sql)
    );
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    return ['code' => $code, 'out' => $out, 'text' => implode("\n", $out)];
}

// ---------------------------------------------------------------------------
// Test 3: Module upgrade 1.8.0 → 1.8.1 adds column (real MariaDB scratch table)
// ---------------------------------------------------------------------------
echo "\n=== Test 3: upgrade SQL adds mhdc_install_api_key ===\n";

$upgradeSqlFile = $root . '/sql/1_8_0-to-1_8_1_upgrade.sql';
$upgradeRaw = is_readable($upgradeSqlFile) ? (string) file_get_contents($upgradeSqlFile) : '';
assert_true(str_contains($upgradeRaw, '#IfMissingColumn module_oe_telehealth_8x8_jitsi mhdc_install_api_key'), 'upgrade file guards missing column');
assert_true(preg_match('/ADD\s+`?mhdc_install_api_key`?\s+TEXT\s+NULL/i', $upgradeRaw) === 1, 'upgrade ALTER adds TEXT NULL column');

$tableSql = is_readable($root . '/table.sql') ? (string) file_get_contents($root . '/table.sql') : '';
assert_true(str_contains($tableSql, 'mhdc_install_api_key'), 'table.sql defines mhdc_install_api_key');
assert_true(str_contains($tableSql, '#IfMissingColumn module_oe_telehealth_8x8_jitsi mhdc_install_api_key'), 'table.sql has idempotent column guard');

include $root . '/version.php';
assert_true(($v_major ?? '') . '.' . ($v_minor ?? '') . '.' . ($v_patch ?? '') === '1.8.1', 'version.php is 1.8.1');
assert_true((int) ($v_database ?? 0) >= 10, 'v_database bumped for schema ship');

$scratch = 'tmp_c3_telehealth_upgrade_' . bin2hex(random_bytes(3));
$create = mysql_cli(
    "DROP TABLE IF EXISTS `{$scratch}`; CREATE TABLE `{$scratch}` ("
    . '`id` int(11) NOT NULL AUTO_INCREMENT,'
    . '`webhook_secret` text,'
    . '`jaas_app_id` text DEFAULT NULL,'
    . "`license_status` varchar(32) NOT NULL DEFAULT 'unconfigured',"
    . 'PRIMARY KEY (`id`)'
    . ') ENGINE=InnoDB'
);
assert_true($create['code'] === 0, 'created 1.8.0-like scratch table');

$before = mysql_cli("SHOW COLUMNS FROM `{$scratch}` LIKE 'mhdc_install_api_key'");
assert_true($before['code'] === 0 && trim($before['text']) === '', 'column absent before upgrade');

$alter = mysql_cli("ALTER TABLE `{$scratch}` ADD `mhdc_install_api_key` TEXT NULL");
assert_true($alter['code'] === 0, 'applied 1.8.1 ALTER successfully');

$after = mysql_cli("SHOW COLUMNS FROM `{$scratch}` LIKE 'mhdc_install_api_key'");
$parts = preg_split('/\s+/', trim($after['text'])) ?: [];
assert_true($after['code'] === 0 && ($parts[0] ?? '') === 'mhdc_install_api_key', 'column present after upgrade');
assert_true(strtoupper((string) ($parts[1] ?? '')) === 'TEXT', 'column type is TEXT');
assert_true(strtoupper((string) ($parts[2] ?? '')) === 'YES', 'column is NULL-able');

$second = mysql_cli("ALTER TABLE `{$scratch}` ADD `mhdc_install_api_key` TEXT NULL");
assert_true($second['code'] !== 0, 'second ALTER fails without guard (proves #IfMissingColumn needed)');
mysql_cli("DROP TABLE IF EXISTS `{$scratch}`");

// ---------------------------------------------------------------------------
// Mock MHDC server for tests 1 + 2
// ---------------------------------------------------------------------------
echo "\n=== Start mock MHDC ===\n";

$stateFile = sys_get_temp_dir() . '/mhdc_c3_state_' . getmypid() . '.json';
$logFile = sys_get_temp_dir() . '/mhdc_c3_log_' . getmypid() . '.jsonl';
@unlink($stateFile);
@unlink($logFile);

$installKey = 'install-key-mock-' . bin2hex(random_bytes(8));
file_put_contents($stateFile, json_encode([
    'status' => 'trialing',
    'has_install_credential' => false,
    'install_api_key' => $installKey,
    'claimed' => false,
], JSON_THROW_ON_ERROR));

$port = null;
$serverProc = null;
$serverBase = null;
for ($tryPort = 8765; $tryPort < 8800; $tryPort++) {
    $cmd = sprintf(
        'MHDC_MOCK_STATE=%s MHDC_MOCK_LOG=%s php -S %s:%d %s >/dev/null 2>&1 & echo $!',
        escapeshellarg($stateFile),
        escapeshellarg($logFile),
        escapeshellarg($loopback),
        $tryPort,
        escapeshellarg($root . '/tests/fixtures/mock_mhdc_server.php')
    );
    $pid = trim((string) shell_exec($cmd));
    if ($pid === '' || !ctype_digit($pid)) {
        continue;
    }
    usleep(250000);
    $fp = @fsockopen($loopback, $tryPort, $errno, $errstr, 0.5);
    if ($fp) {
        fclose($fp);
        $port = $tryPort;
        $serverProc = (int) $pid;
        $serverBase = 'http://' . $loopback . ':' . $port;
        break;
    }
    if (function_exists('posix_kill')) {
        posix_kill((int) $pid, 9);
    } else {
        shell_exec('kill -9 ' . (int) $pid . ' 2>/dev/null');
    }
}

assert_true($serverBase !== null, 'mock MHDC listening on ' . ($serverBase ?? 'none'));

$cleanup = static function () use (&$serverProc, $stateFile, $logFile): void {
    if ($serverProc) {
        if (function_exists('posix_kill')) {
            posix_kill($serverProc, 9);
        } else {
            shell_exec('kill -9 ' . (int) $serverProc . ' 2>/dev/null');
        }
        $serverProc = null;
    }
    @unlink($stateFile);
    @unlink($logFile);
};
register_shutdown_function($cleanup);

$installUuid = '00000000-0000-4000-8000-0000000000c3';
$sharedKey = 'shared-key-mock-' . bin2hex(random_bytes(8));

ServiceContainer::setCrypto(new TestCrypto());

// ---------------------------------------------------------------------------
// Test 1: License status with shared key claims and stores install key
// ---------------------------------------------------------------------------
echo "\n=== Test 1: license status claims + stores install key ===\n";

clear_mhdc_env();
QueryUtils::reset();
QueryUtils::$columnExists = true;
QueryUtils::$row = [
    'id' => 1,
    'mhdc_install_api_key' => null,
    'license_status' => 'unconfigured',
];
putenv('OE_TELEHEALTH_ENV=test');
$_ENV['OE_TELEHEALTH_ENV'] = 'test';
putenv('OE_TELEHEALTH_MHDC_API_KEY=' . $sharedKey);
$_ENV['OE_TELEHEALTH_MHDC_API_KEY'] = $sharedKey;
putenv('OE_TELEHEALTH_MHDC_INSTALL_API_KEY');
unset($_ENV['OE_TELEHEALTH_MHDC_INSTALL_API_KEY']);

$logger = new SystemLogger();
$client = new MhdcClient($serverBase, $logger);
$status = $client->getLicenseStatus($installUuid);

assert_true(($status['status'] ?? '') === 'trialing', 'status is trialing');
assert_true(!empty($status['install_api_key_saved']), 'install_api_key_saved flagged on status');
assert_true(!empty($status['has_install_credential']), 'has_install_credential true after claim');

$storedEnc = QueryUtils::$row['mhdc_install_api_key'] ?? null;
assert_true(is_string($storedEnc) && str_starts_with($storedEnc, 'enc:'), 'install key stored encrypted in settings row');
$crypto = new TestCrypto();
$storedPlain = $crypto->decryptFromDatabase((string) $storedEnc);
assert_true($storedPlain === $installKey, 'decrypted stored key matches claimed install key');
assert_true(getenv('OE_TELEHEALTH_MHDC_INSTALL_API_KEY') === $installKey, 'process env set to install key after claim');

$logLines = is_readable($logFile) ? file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
$parsedLogs = array_map(static fn ($l) => json_decode((string) $l, true), $logLines ?: []);
$statusReq = null;
$claimReq = null;
foreach ($parsedLogs as $entry) {
    if (!is_array($entry)) {
        continue;
    }
    if (($entry['method'] ?? '') === 'GET' && str_contains((string) ($entry['path'] ?? ''), 'license/status')) {
        $statusReq = $entry;
    }
    if (($entry['method'] ?? '') === 'POST' && str_contains((string) ($entry['path'] ?? ''), 'credentials/claim')) {
        $claimReq = $entry;
    }
}
assert_true($statusReq !== null, 'mock received license status GET');
assert_true(($statusReq['headers']['x-telehealth-api-key'] ?? null) === $sharedKey, 'status used shared X-Telehealth-Api-Key');
assert_true(empty($statusReq['headers']['x-telehealth-install-key']), 'status had no install key yet');
assert_true($claimReq !== null, 'mock received credentials claim POST');
assert_true(($claimReq['headers']['x-telehealth-api-key'] ?? null) === $sharedKey, 'claim used shared API key');

// ---------------------------------------------------------------------------
// Test 2: Subsequent MHDC calls use install headers
// ---------------------------------------------------------------------------
echo "\n=== Test 2: subsequent MHDC calls use install headers ===\n";

$client2 = new MhdcClient($serverBase, new SystemLogger());
$token = $client2->mintMeetingToken([
    'install_uuid' => $installUuid,
    'room' => 'c3-test-room',
    'user_name' => 'C3 Tester',
    'is_moderator' => true,
]);
assert_true(($token['jwt'] ?? '') === 'mock.jwt.token', 'meeting token minted');
assert_true(($token['app_id'] ?? '') === 'mock-app', 'meeting app_id returned');

$logLines2 = is_readable($logFile) ? file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
$parsedLogs2 = array_map(static fn ($l) => json_decode((string) $l, true), $logLines2 ?: []);
$tokenReq = null;
foreach ($parsedLogs2 as $entry) {
    if (!is_array($entry)) {
        continue;
    }
    if (($entry['method'] ?? '') === 'POST' && str_contains((string) ($entry['path'] ?? ''), 'meetings/token')) {
        $tokenReq = $entry;
    }
}
assert_true($tokenReq !== null, 'mock received meetings/token POST');
assert_true(($tokenReq['headers']['x-telehealth-install-uuid'] ?? null) === $installUuid, 'token sent X-Telehealth-Install-Uuid');
assert_true(($tokenReq['headers']['x-telehealth-install-key'] ?? null) === $installKey, 'token sent X-Telehealth-Install-Key');
assert_true(empty($tokenReq['headers']['x-telehealth-api-key']), 'token did not fall back to shared API key');

clear_mhdc_env();
putenv('OE_TELEHEALTH_ENV=test');
assert_true(is_string(QueryUtils::$row['mhdc_install_api_key'] ?? null), 'DB row still has encrypted key');
putenv('OE_TELEHEALTH_MHDC_API_KEY=' . $sharedKey);
$client3 = new MhdcClient($serverBase, new SystemLogger());
$token2 = $client3->mintMeetingToken([
    'install_uuid' => $installUuid,
    'room' => 'c3-test-room-2',
]);
assert_true(($token2['jwt'] ?? '') !== '', 'token mint works with DB install key only');

$logLines3 = is_readable($logFile) ? file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
$parsedLogs3 = array_map(static fn ($l) => json_decode((string) $l, true), $logLines3 ?: []);
$lastToken = null;
foreach ($parsedLogs3 as $entry) {
    if (!is_array($entry)) {
        continue;
    }
    if (($entry['method'] ?? '') === 'POST' && str_contains((string) ($entry['path'] ?? ''), 'meetings/token')) {
        $lastToken = $entry;
    }
}
assert_true(($lastToken['headers']['x-telehealth-install-key'] ?? null) === $installKey, 'DB-backed install key used when env empty');
assert_true(empty($lastToken['headers']['x-telehealth-api-key']), 'shared key not sent when install key available from DB');

// ---------------------------------------------------------------------------
// Optional: live MHDC smoke (shared key auth only)
// ---------------------------------------------------------------------------
echo "\n=== Optional live MHDC smoke (read-only status) ===\n";
$liveNote = 'skipped';
$localCfgPath = $root . '/config/mhdc.local.php';
if (is_readable($localCfgPath)) {
    $cfg = include $localCfgPath;
    $liveKey = is_array($cfg) ? trim((string) ($cfg['api_key'] ?? '')) : '';
    $liveBase = is_array($cfg) ? rtrim(trim((string) ($cfg['base_url'] ?? 'https://app.myhealthdataconnect.com')), '/') : '';
    if ($liveKey !== '') {
        $uuidRow = mysql_cli("SELECT gl_value FROM globals WHERE gl_name='unique_installation_id' LIMIT 1");
        $uuid = trim($uuidRow['text']);
        if ($uuid !== '') {
            $url = $liveBase . '/api/telehealth/v1/license/status?' . http_build_query(['install_uuid' => $uuid]);
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => "Accept: application/json\r\nX-Telehealth-Api-Key: {$liveKey}\r\n",
                    'timeout' => 20,
                    'ignore_errors' => true,
                ],
            ]);
            $raw = @file_get_contents($url, false, $ctx);
            $statusLine = $http_response_header[0] ?? '';
            preg_match('/\s(\d{3})\s/', $statusLine, $mm);
            $code = isset($mm[1]) ? (int) $mm[1] : 0;
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            $liveNote = "HTTP {$code}; body_keys=" . (is_array($decoded) ? implode(',', array_keys($decoded)) : 'non-json');
            assert_true($code > 0, 'live MHDC reachable (status code observed)');
            assert_true(in_array($code, [200, 401, 403, 404, 422], true), 'live MHDC returned expected auth/business status');
            if ($code === 200 && is_array($decoded)) {
                assert_true(isset($decoded['status']) || isset($decoded['allowed']), 'live status payload has status/allowed');
                $liveNote .= '; status=' . ($decoded['status'] ?? 'n/a')
                    . '; has_install_credential=' . (!empty($decoded['has_install_credential']) ? 'yes' : 'no');
            }
            echo "LIVE: $liveNote\n";
        } else {
            echo "LIVE: skipped (no unique_installation_id in openemr703)\n";
            $liveNote = 'skipped (no unique_installation_id)';
        }
    } else {
        echo "LIVE: skipped (no api_key in mhdc.local.php)\n";
        $liveNote = 'skipped (no api_key)';
    }
} else {
    echo "LIVE: skipped (no mhdc.local.php)\n";
}

$cleanup();

$reportPath = $root . '/tests/MHDC_C3_TEST_PLAN_RESULTS.md';
$passCount = count(array_filter($results, static fn ($r) => $r['pass']));
$failCount = count(array_filter($results, static fn ($r) => !$r['pass']));
$lines = [
    '# PR #5 test plan results (C3 install credentials)',
    '',
    'Date: ' . gmdate('Y-m-d H:i:s') . ' UTC',
    'Branch: security/mhdc-install-credentials',
    'Runner: `php tests/unit/MhdcInstallCredentialTest.php`',
    '',
    '## Summary',
    '',
    "- Assertions passed: **{$passCount}**",
    "- Assertions failed: **{$failCount}**",
    '- Overall: **' . ($failures === 0 ? 'PASS' : 'FAIL') . '**',
    '',
    '## Test plan mapping',
    '',
    '| # | Plan item | Result | Notes |',
    '|---|-----------|--------|-------|',
    '| 1 | License status with shared key claims and stores install key | '
        . (all_plan_pass($results, ['status is trialing', 'install_api_key_saved', 'decrypted stored key']) ? 'PASS' : 'FAIL')
        . ' | Mock MHDC: status with shared `X-Telehealth-Api-Key` auto-claims; key stored encrypted |',
    '| 2 | Subsequent MHDC calls use install headers | '
        . (all_plan_pass($results, ['X-Telehealth-Install-Uuid', 'X-Telehealth-Install-Key', 'did not fall back']) ? 'PASS' : 'FAIL')
        . ' | `meetings/token` used install headers; shared key not sent |',
    '| 3 | Module upgrade 1.8.0 → 1.8.1 adds column | '
        . (all_plan_pass($results, ['applied 1.8.1 ALTER', 'column present after upgrade', 'column type is TEXT']) ? 'PASS' : 'FAIL')
        . ' | Scratch table ALTER from upgrade SQL; TEXT NULL |',
    '',
    '## Assertion log',
    '',
];
foreach ($results as $r) {
    $lines[] = '- ' . ($r['pass'] ? 'PASS' : 'FAIL') . ': ' . $r['msg'];
}
$lines[] = '';
$lines[] = '## Live MHDC';
$lines[] = '';
$lines[] = $liveNote;
$lines[] = '';
$lines[] = '## Environment notes';
$lines[] = '';
$lines[] = '- openemr703 does not currently have `module_oe_telehealth_8x8_jitsi` installed; upgrade verified on a scratch table with the same ALTER as `sql/1_8_0-to-1_8_1_upgrade.sql`.';
$lines[] = '- Claim/store/header behavior verified against local mock MHDC (`tests/fixtures/mock_mhdc_server.php`) with OpenEMR stubs (`tests/fixtures/openemr_stubs.php`).';
$lines[] = '- Live claim against production MHDC was not force-run from this harness to avoid rotating real install credentials; optional read-only status smoke is reported above when configured.';
$lines[] = '';
file_put_contents($reportPath, implode("\n", $lines));
echo "\nReport written to tests/MHDC_C3_TEST_PLAN_RESULTS.md\n";

if ($failures > 0) {
    echo "\n$failures FAILURE(S)\n";
    exit(1);
}
echo "\nALL C3 TEST PLAN CHECKS PASSED\n";
exit(0);

/**
 * @param list<array{pass:bool,msg:string}> $results
 * @param list<string> $needles
 */
function all_plan_pass(array $results, array $needles): bool
{
    foreach ($needles as $n) {
        $found = false;
        foreach ($results as $r) {
            if ($r['pass'] && str_contains($r['msg'], $n)) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            return false;
        }
    }
    return true;
}
