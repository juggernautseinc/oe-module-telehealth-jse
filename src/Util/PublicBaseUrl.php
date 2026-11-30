<?php

/**
 * Public site base URL for invite links and Stripe return URLs.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Util;

final class PublicBaseUrl
{
    /**
     * Prefer env, then module setting, then request host (dev fallback).
     */
    public static function resolve(?string $configured = null): string
    {
        $env = trim((string) getenv('OE_TELEHEALTH_PUBLIC_BASE_URL'));
        if ($env !== '') {
            return rtrim($env, '/');
        }

        $configured = trim((string) $configured);
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        $httpsOn = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        $scheme = $httpsOn ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));

        return $scheme . '://' . $host;
    }
}
