<?php

declare(strict_types=1);

/**
 * Tiny mock MHDC HTTP server for C3 credential claim + auth header tests.
 * Started by MhdcInstallCredentialTest.php on 127.0.0.1.
 */

$stateFile = getenv('MHDC_MOCK_STATE') ?: sys_get_temp_dir() . '/mhdc_mock_state.json';
$logFile = getenv('MHDC_MOCK_LOG') ?: sys_get_temp_dir() . '/mhdc_mock_log.jsonl';

function load_state(string $path): array
{
    if (!is_readable($path)) {
        return [
            'status' => 'trialing',
            'has_install_credential' => false,
            'install_api_key' => 'install-key-mock-' . bin2hex(random_bytes(8)),
            'claimed' => false,
        ];
    }
    $data = json_decode((string) file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function save_state(string $path, array $state): void
{
    file_put_contents($path, json_encode($state, JSON_THROW_ON_ERROR));
}

function append_log(string $path, array $entry): void
{
    file_put_contents($path, json_encode($entry, JSON_THROW_ON_ERROR) . "\n", FILE_APPEND);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
$headers = function_exists('getallheaders') ? getallheaders() : [];
// Normalize header keys
$norm = [];
foreach ($headers as $k => $v) {
    $norm[strtolower((string) $k)] = (string) $v;
}
$raw = file_get_contents('php://input') ?: '';
$body = json_decode($raw, true);
if (!is_array($body)) {
    $body = [];
}

$state = load_state($stateFile);

append_log($logFile, [
    'ts' => date('c'),
    'method' => $method,
    'path' => $path,
    'headers' => [
        'x-telehealth-api-key' => $norm['x-telehealth-api-key'] ?? null,
        'x-telehealth-install-uuid' => $norm['x-telehealth-install-uuid'] ?? null,
        'x-telehealth-install-key' => $norm['x-telehealth-install-key'] ?? null,
    ],
    'query' => $_GET,
    'body_keys' => array_keys($body),
]);

header('Content-Type: application/json');

if ($method === 'GET' && str_contains($path, '/api/telehealth/v1/license/status')) {
    echo json_encode([
        'allowed' => true,
        'status' => $state['status'] ?? 'trialing',
        'has_install_credential' => !empty($state['has_install_credential']),
        'trial_end' => date('c', time() + 86400 * 10),
    ], JSON_THROW_ON_ERROR);
    exit;
}

if ($method === 'POST' && str_contains($path, '/api/telehealth/v1/license/credentials/claim')) {
    $key = (string) ($state['install_api_key'] ?? 'install-key-missing');
    $state['claimed'] = true;
    $state['has_install_credential'] = true;
    if (!empty($body['rotate'])) {
        $key = 'install-key-rotated-' . bin2hex(random_bytes(4));
        $state['install_api_key'] = $key;
    }
    save_state($stateFile, $state);
    echo json_encode([
        'install_api_key' => $key,
        'has_install_credential' => true,
        'rotated' => !empty($body['rotate']),
    ], JSON_THROW_ON_ERROR);
    exit;
}

if ($method === 'POST' && str_contains($path, '/api/telehealth/v1/meetings/token')) {
    // Require install headers after claim path for test #2
    $installKey = $norm['x-telehealth-install-key'] ?? '';
    $installUuid = $norm['x-telehealth-install-uuid'] ?? '';
    if ($installKey === '' || $installUuid === '') {
        http_response_code(401);
        echo json_encode(['error' => 'missing_install_headers'], JSON_THROW_ON_ERROR);
        exit;
    }
    echo json_encode([
        'jwt' => 'mock.jwt.token',
        'app_id' => 'mock-app',
        'room' => $body['room'] ?? 'room',
        'expires_at' => time() + 3600,
        'allowed' => true,
        'status' => 'trialing',
    ], JSON_THROW_ON_ERROR);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'not_found', 'path' => $path], JSON_THROW_ON_ERROR);
