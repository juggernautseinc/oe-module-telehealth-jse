<?php

/**
 * Download remote files with SSRF protections and DNS TOCTOU mitigation.
 *
 * Resolves the hostname once, rejects blocked addresses, then pins the HTTP
 * connection to a validated IP (curl CURLOPT_RESOLVE or stream CONNECT-by-IP
 * with TLS peer_name / Host header) so a later DNS change cannot retarget
 * the request.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Security;

use GuzzleHttp\Client;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthRecordingException;
use Psr\Http\Message\ResponseInterface;

final class SafeOutboundDownloader
{
    /** @var list<string> */
    private const DEFAULT_HOST_SUFFIXES = [
        '8x8.vc',
        'jitsi.net',
        '8x8.com',
        'cloudflarestorage.com',
        'amazonaws.com',
        'storage.googleapis.com',
    ];

    private ?Client $http;

    private DnsResolverInterface $dns;

    /** @var list<string> */
    private array $hostSuffixes;

    /**
     * Last successful pin metadata (for tests / diagnostics).
     *
     * @var array{host: string, ip: string, port: int, method: string}|null
     */
    private ?array $lastPin = null;

    public function __construct(
        ?Client $http = null,
        ?array $hostSuffixes = null,
        ?DnsResolverInterface $dns = null
    ) {
        $this->http = $http;
        $this->dns = $dns ?? new PhpDnsResolver();
        $this->hostSuffixes = $hostSuffixes ?? self::DEFAULT_HOST_SUFFIXES;
        $extra = trim((string) getenv('OE_TELEHEALTH_DOWNLOAD_HOST_SUFFIXES'));
        if ($extra !== '') {
            foreach (preg_split('/[\s,]+/', $extra) ?: [] as $part) {
                $part = strtolower(trim($part));
                if ($part !== '') {
                    $this->hostSuffixes[] = ltrim($part, '.');
                }
            }
        }
    }

    /**
     * Validate URL policy and DNS (resolve once). Does not perform HTTP I/O
     * beyond DNS when using PhpDnsResolver.
     *
     * @return array{
     *     url: string,
     *     scheme: string,
     *     host: string,
     *     port: int,
     *     path: string,
     *     query: string,
     *     safe_ips: list<string>
     * }
     *
     * @throws TelehealthRecordingException
     */
    public function assertSafeUrl(string $url): array
    {
        return $this->analyzeUrl($url);
    }

    /**
     * @return array{bytes: string, content_type: string, status: int}
     *
     * @throws TelehealthRecordingException
     */
    public function download(string $url, int $maxBytes): array
    {
        $meta = $this->analyzeUrl($url);
        $pinIp = $meta['safe_ips'][0];
        $this->lastPin = null;

        if (class_exists(Client::class) && extension_loaded('curl') && defined('CURLOPT_RESOLVE')) {
            try {
                $response = $this->downloadPinnedWithGuzzle($meta, $pinIp);
                $this->lastPin = [
                    'host' => $meta['host'],
                    'ip' => $pinIp,
                    'port' => $meta['port'],
                    'method' => 'guzzle_resolve',
                ];
                return $this->readLimitedBody($response, $maxBytes);
            } catch (TelehealthRecordingException $e) {
                throw $e;
            } catch (\Throwable $e) {
                // Fall through to stream pin.
            }
        }

        $result = $this->downloadPinnedWithStream($meta, $pinIp, $maxBytes);
        $this->lastPin = [
            'host' => $meta['host'],
            'ip' => $pinIp,
            'port' => $meta['port'],
            'method' => 'stream_ip',
        ];
        return $result;
    }

    /**
     * @return array{host: string, ip: string, port: int, method: string}|null
     */
    public function getLastPin(): ?array
    {
        return $this->lastPin;
    }

    /**
     * @return array{
     *     url: string,
     *     scheme: string,
     *     host: string,
     *     port: int,
     *     path: string,
     *     query: string,
     *     safe_ips: list<string>
     * }
     */
    private function analyzeUrl(string $url): array
    {
        $url = trim($url);
        if ($url === '') {
            throw new TelehealthRecordingException('Download URL is empty.');
        }

        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new TelehealthRecordingException('Download URL is malformed.');
        }

        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme !== 'https') {
            throw new TelehealthRecordingException('Download URL must use HTTPS.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new TelehealthRecordingException('Download URL must not include credentials.');
        }

        $host = strtolower((string) $parts['host']);
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            throw new TelehealthRecordingException('Download host is not allowed.');
        }

        // Literal IPs skip hostname allowlisting and complicate TLS pinning.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            throw new TelehealthRecordingException('Download host must be a DNS name, not an IP address.');
        }

        if (!$this->hostIsAllowlisted($host)) {
            throw new TelehealthRecordingException('Download host is not on the allowlist.');
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : 443;
        if ($port <= 0 || $port > 65535) {
            throw new TelehealthRecordingException('Download URL port is invalid.');
        }

        $path = (string) ($parts['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }
        $query = isset($parts['query']) ? (string) $parts['query'] : '';

        $resolved = $this->dns->resolve($host);
        if ($resolved === []) {
            throw new TelehealthRecordingException('Download host did not resolve to any address.');
        }

        $safeIps = [];
        foreach ($resolved as $ip) {
            $ip = trim((string) $ip);
            if ($ip === '') {
                continue;
            }
            if ($this->isBlockedIp($ip)) {
                throw new TelehealthRecordingException('Download host resolves to a blocked address.');
            }
            $safeIps[] = $ip;
        }

        if ($safeIps === []) {
            throw new TelehealthRecordingException('Download host did not resolve to an allowed address.');
        }

        return [
            'url' => $url,
            'scheme' => $scheme,
            'host' => $host,
            'port' => $port,
            'path' => $path,
            'query' => $query,
            'safe_ips' => array_values(array_unique($safeIps)),
        ];
    }

    /**
     * @param array{
     *     url: string,
     *     host: string,
     *     port: int,
     *     path: string,
     *     query: string,
     *     safe_ips: list<string>
     * } $meta
     */
    private function downloadPinnedWithGuzzle(array $meta, string $pinIp): ResponseInterface
    {
        $client = $this->httpClient();
        $resolveEntry = sprintf('%s:%d:%s', $meta['host'], $meta['port'], $pinIp);

        return $client->get($meta['url'], [
            'headers' => [
                'Accept' => '*/*',
                'Host' => $meta['host'],
            ],
            'allow_redirects' => false,
            'http_errors' => false,
            'curl' => [
                CURLOPT_RESOLVE => [$resolveEntry],
            ],
        ]);
    }

    /**
     * @param array{
     *     host: string,
     *     port: int,
     *     path: string,
     *     query: string
     * } $meta
     *
     * @return array{bytes: string, content_type: string, status: int}
     */
    private function downloadPinnedWithStream(array $meta, string $pinIp, int $maxBytes): array
    {
        $authority = $this->formatAuthorityForUrl($pinIp, $meta['port']);
        $path = $meta['path'];
        if ($meta['query'] !== '') {
            $path .= '?' . $meta['query'];
        }
        $pinnedUrl = 'https://' . $authority . $path;

        $headerLines = [
            'Host: ' . $meta['host'],
            'Accept: */*',
            'Connection: close',
        ];

        $opts = [
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headerLines) . "\r\n",
                'timeout' => 120,
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $meta['host'],
                'SNI_enabled' => true,
            ],
        ];

        $context = stream_context_create($opts);
        $raw = @file_get_contents($pinnedUrl, false, $context);
        if ($raw === false) {
            throw new TelehealthRecordingException('Unable to download remote file (pinned stream request failed).');
        }

        $statusLine = $http_response_header[0] ?? '';
        $status = 0;
        if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
            $status = (int) $m[1];
        }
        if ($status < 200 || $status >= 300) {
            throw new TelehealthRecordingException('Failed to download remote file. HTTP status ' . $status);
        }

        $contentType = '';
        foreach ($http_response_header ?? [] as $hdr) {
            if (stripos($hdr, 'Content-Type:') === 0) {
                $contentType = trim(substr($hdr, strlen('Content-Type:')));
            }
            if (stripos($hdr, 'Content-Length:') === 0) {
                $len = trim(substr($hdr, strlen('Content-Length:')));
                if (ctype_digit($len) && (int) $len > $maxBytes) {
                    throw new TelehealthRecordingException('Remote file exceeds maximum allowed size.');
                }
            }
        }

        if (strlen($raw) > $maxBytes) {
            throw new TelehealthRecordingException('Remote file exceeds maximum allowed size.');
        }
        if ($raw === '') {
            throw new TelehealthRecordingException('Downloaded file was empty.');
        }

        return [
            'bytes' => $raw,
            'content_type' => $contentType,
            'status' => $status,
        ];
    }

    private function formatAuthorityForUrl(string $ip, int $port): string
    {
        $hostPart = $ip;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $hostPart = '[' . $ip . ']';
        }
        if ($port !== 443) {
            return $hostPart . ':' . $port;
        }
        return $hostPart;
    }

    private function httpClient(): Client
    {
        if ($this->http === null) {
            if (!class_exists(Client::class)) {
                throw new TelehealthRecordingException('HTTP client (Guzzle) is not available.');
            }
            $this->http = new Client([
                'timeout' => 120,
                'connect_timeout' => 10,
                'http_errors' => false,
                'allow_redirects' => false,
            ]);
        }
        return $this->http;
    }

    /**
     * @return array{bytes: string, content_type: string, status: int}
     */
    private function readLimitedBody(ResponseInterface $response, int $maxBytes): array
    {
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new TelehealthRecordingException('Failed to download remote file. HTTP status ' . $status);
        }

        $contentType = $response->getHeaderLine('Content-Type');
        $contentLength = $response->getHeaderLine('Content-Length');
        if ($contentLength !== '' && ctype_digit($contentLength) && (int) $contentLength > $maxBytes) {
            throw new TelehealthRecordingException('Remote file exceeds maximum allowed size.');
        }

        $body = $response->getBody();
        $bytes = '';
        while (!$body->eof()) {
            $chunk = $body->read(8192);
            if ($chunk === '') {
                break;
            }
            $bytes .= $chunk;
            if (strlen($bytes) > $maxBytes) {
                throw new TelehealthRecordingException('Remote file exceeds maximum allowed size.');
            }
        }

        if ($bytes === '') {
            throw new TelehealthRecordingException('Downloaded file was empty.');
        }

        return [
            'bytes' => $bytes,
            'content_type' => $contentType,
            'status' => $status,
        ];
    }

    private function hostIsAllowlisted(string $host): bool
    {
        foreach ($this->hostSuffixes as $suffix) {
            $suffix = strtolower(ltrim($suffix, '.'));
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return true;
            }
        }
        return false;
    }

    public function isBlockedIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return true;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return true;
            }
            $long = ip2long($ip);
            if ($long === false) {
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
            if (($long & 0xFF000000) === 0x7F000000) {
                return true;
            }
            if (($long & 0xFFFF0000) === 0xA9FE0000) {
                return true;
            }
            if (($long & 0xFF000000) === 0x00000000) {
                return true;
            }
            if (($long & 0xFFC00000) === 0x64400000) {
                return true;
            }
            return false;
        }

        $normalized = strtolower($ip);
        if (
            !filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            )
        ) {
            return true;
        }
        if ($normalized === '::1' || str_starts_with($normalized, 'fe80:') || str_starts_with($normalized, 'fc') || str_starts_with($normalized, 'fd')) {
            return true;
        }
        if (str_starts_with($normalized, '::ffff:')) {
            $v4 = substr($normalized, 7);
            return $this->isBlockedIp($v4);
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function getHostSuffixes(): array
    {
        return $this->hostSuffixes;
    }
}
