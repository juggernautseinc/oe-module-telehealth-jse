<?php

/**
 * Resolve hostnames to IP addresses for outbound SSRF checks / pinning.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Security;

interface DnsResolverInterface
{
    /**
     * @return list<string> IPv4 and/or IPv6 address strings (may be empty)
     */
    public function resolve(string $host): array;
}
