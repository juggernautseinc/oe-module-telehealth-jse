<?php

/**
 * Verify 8x8 JaaS webhook signatures (HMAC-SHA256 over timestamp.payload).
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Security;

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;

final class WebhookSignatureVerifier
{
    public const MAX_SKEW_SECONDS = 300;

    private ?ModuleSettings $settings;

    /** @var object|null */
    private $logger;

    public function __construct(?ModuleSettings $settings = null, $logger = null)
    {
        $this->settings = $settings;
        $this->logger = $logger;
        if ($this->logger === null && class_exists(\OpenEMR\Common\Logging\SystemLogger::class)) {
            $this->logger = new \OpenEMR\Common\Logging\SystemLogger();
        }
    }

    public function verify(string $payload): bool
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $headers = array_change_key_case($headers ?: [], CASE_LOWER);
        $signature = (string) ($headers['x-webhook-signature'] ?? '');
        $timestamp = (string) ($headers['x-webhook-timestamp'] ?? '');

        if ($signature === '' || $timestamp === '') {
            $this->log('warning', 'Telehealth webhook signature or timestamp header missing');
            return false;
        }

        if (!ctype_digit($timestamp) && !preg_match('/^\d+(\.\d+)?$/', $timestamp)) {
            $this->log('warning', 'Telehealth webhook timestamp is not numeric');
            return false;
        }

        $skew = abs(time() - (int) $timestamp);
        if ($skew > self::MAX_SKEW_SECONDS) {
            $this->log('warning', 'Telehealth webhook timestamp outside allowed skew window', [
                'skew_seconds' => $skew,
            ]);
            return false;
        }

        $settings = $this->settings ?? new ModuleSettings();
        $webhookSecret = trim((string) $settings->getWebhookSecret());
        if ($webhookSecret === '') {
            $this->log('error', 'Webhook secret not configured; rejecting webhook (fail closed)');
            return false;
        }

        if ($this->isDevBypassEnabled()) {
            $this->log('warning', 'Telehealth webhook signature bypass enabled (non-production only)');
            return true;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $webhookSecret);
        $valid = hash_equals($expected, $signature);
        if (!$valid) {
            $this->log('error', 'Telehealth webhook signature verification failed', [
                'received_present' => $signature !== '',
                'timestamp_present' => $timestamp !== '',
            ]);
        }

        return $valid;
    }

    public function isDevBypassEnabled(): bool
    {
        $flag = strtolower(trim((string) (getenv('OE_TELEHEALTH_WEBHOOK_DEV_BYPASS') ?: '')));
        if ($flag !== '1' && $flag !== 'true') {
            return false;
        }

        $env = strtolower(trim((string) (getenv('OE_TELEHEALTH_ENV') ?: getenv('APP_ENV') ?: 'production')));
        return in_array($env, ['dev', 'development', 'local', 'test', 'testing'], true);
    }

    /** @param array<string, mixed> $context */
    private function log(string $level, string $message, array $context = []): void
    {
        if ($this->logger === null) {
            return;
        }
        if ($level === 'error' && method_exists($this->logger, 'error')) {
            $this->logger->error($message, $context);
            return;
        }
        if (method_exists($this->logger, 'warning')) {
            $this->logger->warning($message, $context);
        }
    }
}
