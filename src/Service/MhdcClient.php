<?php

/**
 * HTTP client for MHDC telehealth license APIs.
 * Stripe secrets never live in this module — only MHDC holds them.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Service;

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthLicenseException;
use OpenEMR\Common\Http\oeHttp;
use OpenEMR\Common\Logging\SystemLogger;
use Psr\Log\LoggerInterface;

class MhdcClient implements MhdcClientInterface
{
    private const DEFAULT_BASE_URL = 'https://app.myhealthdataconnect.com';

    private string $baseUrl;
    private LoggerInterface $logger;

    public function __construct(?string $baseUrl = null, ?LoggerInterface $logger = null)
    {
        $local = $this->loadLocalConfig();
        $envBase = trim((string) getenv('OE_TELEHEALTH_MHDC_BASE_URL'));
        if ($envBase === '' && !empty($local['base_url'])) {
            $envBase = trim((string) $local['base_url']);
        }
        $this->baseUrl = rtrim($baseUrl ?: ($envBase !== '' ? $envBase : self::DEFAULT_BASE_URL), '/');
        $this->logger = $logger ?? new SystemLogger();

        // Prefer process env. File api_key only for non-production / local Docker hosts (C4).
        $envKey = trim((string) getenv('OE_TELEHEALTH_MHDC_API_KEY'));
        $appEnvRaw = getenv('OE_TELEHEALTH_ENV') ?: getenv('APP_ENV') ?: '';
        $appEnv = strtolower(trim((string) $appEnvRaw));
        if ($appEnv === '') {
            // Unset env: treat as production unless request is clearly local dev.
            $appEnv = $this->isLocalDevHost() ? 'local' : 'production';
        }
        $allowFileKey = in_array($appEnv, ['dev', 'development', 'local', 'test', 'testing'], true)
            || getenv('OE_TELEHEALTH_ALLOW_LOCAL_MHDC_KEY') === '1';
        if ($envKey === '' && !empty($local['api_key'])) {
            if ($allowFileKey) {
                putenv('OE_TELEHEALTH_MHDC_API_KEY=' . $local['api_key']);
                $_ENV['OE_TELEHEALTH_MHDC_API_KEY'] = $local['api_key'];
            } else {
                $this->logger->error('MHDC api_key in mhdc.local.php ignored in production; set OE_TELEHEALTH_MHDC_API_KEY');
            }
        }
    }

    /**
     * @return array{base_url?: string, api_key?: string}
     */
    private function loadLocalConfig(): array
    {
        $path = dirname(__DIR__, 2) . '/config/mhdc.local.php';
        if (!is_readable($path)) {
            return [];
        }
        $cfg = include $path;
        return is_array($cfg) ? $cfg : [];
    }

    /**
     * True for local Docker / workstation hosts (not production clinic domains).
     */
    private function isLocalDevHost(): bool
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        $host = preg_replace('/:\d+$/', '', $host) ?: $host;
        if ($host === '' || $host === 'localhost' || $host === '::1') {
            return true;
        }
        if (str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($host);
            // loopback 127.0.0.0/8 and RFC1918 private ranges used by local Docker
            if ($long !== false) {
                if (($long & 0xFF000000) === 0x7F000000) {
                    return true;
                }
                if (($long & 0xFF000000) === 0x0A000000) {
                    return true;
                }
                if (($long & 0xFFF00000) === 0xAC100000) {
                    return true;
                }
                if (($long & 0xFFFF0000) === 0xC0A80000) {
                    return true;
                }
            }
        }
        return false;
    }

    public function startCheckout(array $payload): array
    {
        $response = $this->request('POST', '/api/telehealth/v1/license/checkout/start', $payload);
        if (empty($response['checkout_url'])) {
            throw new TelehealthLicenseException('MHDC checkout response missing checkout_url.');
        }
        return $response;
    }

    public function getLicenseStatus(string $installUuid): array
    {
        $query = http_build_query(['install_uuid' => $installUuid]);
        return $this->request('GET', '/api/telehealth/v1/license/status?' . $query);
    }

    public function createBillingPortal(string $installUuid, string $returnUrl): array
    {
        $response = $this->request('POST', '/api/telehealth/v1/license/portal', [
            'install_uuid' => $installUuid,
            'return_url' => $returnUrl,
        ]);
        if (empty($response['portal_url'])) {
            throw new TelehealthLicenseException('MHDC portal response missing portal_url.');
        }
        return $response;
    }


    public function mintMeetingToken(array $payload): array
    {
        $response = $this->request('POST', '/api/telehealth/v1/meetings/token', $payload);
        if (empty($response['jwt']) || empty($response['app_id'])) {
            throw new TelehealthLicenseException('MHDC meeting token response missing jwt or app_id.');
        }
        return $response;
    }

    public function syncSeats(array $payload): array
    {
        return $this->request('POST', '/api/telehealth/v1/license/seats', $payload);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $url = $this->baseUrl . $path;

        try {
            // Prefer oeHttp when available; fall back to file_get_contents stream.
            if (class_exists(oeHttp::class)) {
                $headers = [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ];
                $apiKey = trim((string) getenv('OE_TELEHEALTH_MHDC_API_KEY'));
                if ($apiKey !== '') {
                    $headers['X-Telehealth-Api-Key'] = $apiKey;
                }
                $client = oeHttp::usingHeaders($headers);
                if (strtoupper($method) === 'GET') {
                    $httpResponse = $client->get($url);
                } else {
                    $httpResponse = $client->post($url, $body ?? []);
                }
                $status = method_exists($httpResponse, 'status') ? (int) $httpResponse->status() : 0;
                $raw = method_exists($httpResponse, 'body') ? (string) $httpResponse->body() : '';
                if ($status >= 400) {
                    throw new TelehealthLicenseException('MHDC HTTP ' . $status . ': ' . $raw);
                }
                $decoded = json_decode($raw, true);
                if (!is_array($decoded)) {
                    throw new TelehealthLicenseException('MHDC returned non-JSON response.');
                }
                return $decoded;
            }
        } catch (TelehealthLicenseException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('oeHttp MHDC request failed; trying stream fallback', [
                'error' => $e->getMessage(),
                'url' => $url,
            ]);
        }

        return $this->streamRequest($method, $url, $body);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function streamRequest(string $method, string $url, ?array $body = null): array
    {
        $apiKey = trim((string) getenv('OE_TELEHEALTH_MHDC_API_KEY'));
        if ($apiKey === '' && isset($GLOBALS['OE_TELEHEALTH_MHDC_API_KEY'])) {
            $apiKey = trim((string) $GLOBALS['OE_TELEHEALTH_MHDC_API_KEY']);
        }

        $headerLines = [
            'Accept: application/json',
            'Content-Type: application/json',
        ];
        if ($apiKey !== '') {
            $headerLines[] = 'X-Telehealth-Api-Key: ' . $apiKey;
        }

        $opts = [
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $headerLines) . "\r\n",
                'timeout' => 30,
                'ignore_errors' => true,
            ],
        ];
        if ($body !== null && strtoupper($method) !== 'GET') {
            $opts['http']['content'] = json_encode($body, JSON_THROW_ON_ERROR);
        }

        $context = stream_context_create($opts);
        $raw = @file_get_contents($url, false, $context);
        if ($raw === false) {
            $this->logger->error('MHDC stream request failed', ['url' => $url]);
            throw new TelehealthLicenseException(
                'Unable to reach license service. Check network connectivity to MHDC.'
            );
        }

        $statusLine = $http_response_header[0] ?? '';
        if (preg_match('/\s(\d{3})\s/', $statusLine, $m) && (int) $m[1] >= 400) {
            throw new TelehealthLicenseException('MHDC HTTP ' . $m[1] . ': ' . $raw);
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new TelehealthLicenseException('MHDC returned invalid JSON: ' . $e->getMessage());
        }

        if (!is_array($decoded)) {
            throw new TelehealthLicenseException('MHDC returned unexpected payload.');
        }

        return $decoded;
    }
}
