<?php

/**
 * Download remote files with SSRF protections for JaaS webhook preauth URLs.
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

    /** @var list<string> */
    private array $hostSuffixes;

    public function __construct(?Client $http = null, ?array $hostSuffixes = null)
    {
        $this->http = $http;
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
     * Validate URL policy (no network I/O except optional DNS).
     *
     * @throws TelehealthRecordingException
     */
    public function assertSafeUrl(string $url): void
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

        $host = strtolower((string) $parts['host']);
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            throw new TelehealthRecordingException('Download host is not allowed.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if ($this->isBlockedIp($host)) {
                throw new TelehealthRecordingException('Download IP address is not allowed.');
            }
        } elseif (!$this->hostIsAllowlisted($host)) {
            throw new TelehealthRecordingException('Download host is not on the allowlist.');
        }

        // Block userinfo tricks
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new TelehealthRecordingException('Download URL must not include credentials.');
        }

        // Resolve DNS when host is a name
        if (!filter_var($host, FILTER_VALIDATE_IP)) {
            $records = @dns_get_record($host, DNS_A + DNS_AAAA) ?: [];
            if ($records === []) {
                // gethostbynamel fallback
                $ips = @gethostbynamel($host) ?: [];
                foreach ($ips as $ip) {
                    if ($this->isBlockedIp($ip)) {
                        throw new TelehealthRecordingException('Download host resolves to a blocked address.');
                    }
                }
            } else {
                foreach ($records as $rec) {
                    $ip = (string) ($rec['ip'] ?? $rec['ipv6'] ?? '');
                    if ($ip !== '' && $this->isBlockedIp($ip)) {
                        throw new TelehealthRecordingException('Download host resolves to a blocked address.');
                    }
                }
            }
        }
    }

    /**
     * @return array{bytes: string, content_type: string, status: int}
     * @throws TelehealthRecordingException
     */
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

    public function download(string $url, int $maxBytes): array
    {
        $this->assertSafeUrl($url);

        $response = $this->httpClient()->get($url, [
            'headers' => [
                'Accept' => '*/*',
            ],
        ]);

        return $this->readLimitedBody($response, $maxBytes);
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
            $long = ip2long($ip);
            if ($long === false) {
                return true;
            }
            // 10.0.0.0/8
            if (($long & 0xFF000000) === 0x0A000000) {
                return true;
            }
            // 172.16.0.0/12
            if (($long & 0xFFF00000) === 0xAC100000) {
                return true;
            }
            // 192.168.0.0/16
            if (($long & 0xFFFF0000) === 0xC0A80000) {
                return true;
            }
            // 127.0.0.0/8
            if (($long & 0xFF000000) === 0x7F000000) {
                return true;
            }
            // 169.254.0.0/16 link-local / metadata
            if (($long & 0xFFFF0000) === 0xA9FE0000) {
                return true;
            }
            // 0.0.0.0/8
            if (($long & 0xFF000000) === 0x00000000) {
                return true;
            }
            // 100.64.0.0/10 CGNAT
            if (($long & 0xFFC00000) === 0x64400000) {
                return true;
            }
            return false;
        }

        $normalized = strtolower($ip);
        if ($normalized === '::1' || str_starts_with($normalized, 'fe80:') || str_starts_with($normalized, 'fc') || str_starts_with($normalized, 'fd')) {
            return true;
        }
        // IPv4-mapped
        if (str_starts_with($normalized, '::ffff:')) {
            $v4 = substr($normalized, 7);
            return $this->isBlockedIp($v4);
        }

        return false;
    }

    /**
     * Exposed for unit tests without network.
     *
     * @return list<string>
     */
    public function getHostSuffixes(): array
    {
        return $this->hostSuffixes;
    }
}
