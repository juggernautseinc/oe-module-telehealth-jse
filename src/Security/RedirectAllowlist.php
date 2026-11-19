<?php

/**
 * Validate external redirect targets (Stripe Checkout / Billing Portal / MHDC).
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Security;

final class RedirectAllowlist
{
    /** @var list<string> */
    private const DEFAULT_SUFFIXES = [
        'stripe.com',
        'myhealthdataconnect.com',
    ];

    public static function isAllowed(string $url, ?array $extraSuffixes = null): bool
    {
        $url = trim($url);
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme !== 'https' && $scheme !== 'http') {
            return false;
        }

        $host = strtolower((string) $parts['host']);
        $suffixes = self::DEFAULT_SUFFIXES;
        if (is_array($extraSuffixes)) {
            foreach ($extraSuffixes as $s) {
                $s = strtolower(trim((string) $s));
                if ($s !== '') {
                    $suffixes[] = ltrim($s, '.');
                }
            }
        }
        $envExtra = trim((string) getenv('OE_TELEHEALTH_REDIRECT_HOST_SUFFIXES'));
        if ($envExtra !== '') {
            foreach (preg_split('/[\s,]+/', $envExtra) ?: [] as $part) {
                $part = strtolower(trim($part));
                if ($part !== '') {
                    $suffixes[] = ltrim($part, '.');
                }
            }
        }

        foreach ($suffixes as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return true;
            }
        }

        // Local dev: localhost / IPv4 loopback only when OE_TELEHEALTH_ENV is non-production.
        $env = strtolower(trim((string) (getenv('OE_TELEHEALTH_ENV') ?: 'production')));
        $isDev = in_array($env, ['dev', 'development', 'local', 'test', 'testing'], true);
        if ($isDev) {
            if ($host === 'localhost' || $host === '::1') {
                return true;
            }
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $long = ip2long($host);
                if ($long !== false && ($long & 0xFF000000) === 0x7F000000) {
                    return true;
                }
            }
        }

        return false;
    }
}
