<?php

/**
 * System DNS resolution for outbound download pinning.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Security;

final class PhpDnsResolver implements DnsResolverInterface
{
    public function resolve(string $host): array
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return [];
        }

        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $rec) {
                if (!is_array($rec)) {
                    continue;
                }
                $ip = (string) ($rec['ip'] ?? $rec['ipv6'] ?? '');
                if ($ip !== '') {
                    $ips[] = $ip;
                }
            }
        }

        if ($ips === []) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                foreach ($v4 as $ip) {
                    $ip = trim((string) $ip);
                    if ($ip !== '') {
                        $ips[] = $ip;
                    }
                }
            }
        }

        // Unique, preserve order
        $seen = [];
        $out = [];
        foreach ($ips as $ip) {
            if (isset($seen[$ip])) {
                continue;
            }
            $seen[$ip] = true;
            $out[] = $ip;
        }

        return $out;
    }
}
