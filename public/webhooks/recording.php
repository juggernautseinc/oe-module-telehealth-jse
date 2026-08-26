<?php

/**
 * JaaS recording webhook endpoint.
 * Configure this URL in the 8x8 console for RECORDING_UPLOADED events.
 */

$ignoreAuth = true;
$sessionAllowWrite = true;

require_once dirname(__FILE__, 6) . '/globals.php';
require_once dirname(__FILE__, 3) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthRecordingException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\RecordingService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;
use OpenEMR\Common\Logging\SystemLogger;

header('Content-Type: application/json');

$logger = new SystemLogger();
$payload = file_get_contents('php://input') ?: '';

try {
    if (!verifyWebhookSignature($payload, $logger)) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Invalid webhook signature']);
        exit;
    }

    $event = json_decode($payload, true);
    if (!is_array($event)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid JSON payload']);
        exit;
    }

    $eventType = strtoupper((string) ($event['eventType'] ?? $event['event_type'] ?? ''));
    $logger->debug('Telehealth recording webhook received', [
        'eventType' => $eventType,
        'sessionId' => $event['sessionId'] ?? null,
    ]);

    if ($eventType === 'RECORDING_UPLOADED') {
        $service = new RecordingService();
        $record = $service->handleRecordingUploaded($event);
        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'recording_id' => $record['id'] ?? null,
            'download_status' => $record['status'] ?? null,
        ]);
        exit;
    }

    // Acknowledge other recording lifecycle events without processing downloads.
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'eventType' => $eventType]);
} catch (TelehealthRecordingException $e) {
    $logger->error('Telehealth recording webhook business error', ['error' => $e->getMessage()]);
    http_response_code(422);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    $logger->error('Telehealth recording webhook failed', ['error' => $e->getMessage()]);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
}

/**
 * Verifies the webhook signature from 8x8.
 */
function verifyWebhookSignature(string $payload, SystemLogger $logger): bool
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $headers = array_change_key_case($headers ?: [], CASE_LOWER);
    $signature = (string) ($headers['x-webhook-signature'] ?? '');
    $timestamp = (string) ($headers['x-webhook-timestamp'] ?? '');

    if ($signature === '' || $timestamp === '') {
        $logger->warning('Recording webhook signature or timestamp header missing');
        return false;
    }

    if (!ctype_digit($timestamp) && !preg_match('/^\d+(\.\d+)?$/', $timestamp)) {
        $logger->warning('Recording webhook timestamp is not numeric');
        return false;
    }
    $skew = abs(time() - (int) $timestamp);
    if ($skew > 300) {
        $logger->warning('Recording webhook timestamp outside allowed skew window', [
            'skew_seconds' => $skew,
        ]);
        return false;
    }

    $moduleSettings = new ModuleSettings();
    $webhookSecret = trim((string) $moduleSettings->getWebhookSecret());
    if ($webhookSecret === '') {
        $logger->error('Webhook secret not configured; rejecting recording webhook (fail closed)');
        return false;
    }

    $appEnv = strtolower(trim((string) (getenv('OE_TELEHEALTH_WEBHOOK_DEV_BYPASS') ?: '')));
    if ($appEnv === '1' || $appEnv === 'true') {
        $logger->warning('Recording webhook signature bypass enabled via OE_TELEHEALTH_WEBHOOK_DEV_BYPASS');
        return true;
    }

    $expectedSignature = hash_hmac('sha256', $timestamp . '.' . $payload, $webhookSecret);
    $isValid = hash_equals($expectedSignature, $signature);
    if (!$isValid) {
        $logger->error('Recording webhook signature verification failed', [
            'received_present' => $signature !== '',
            'timestamp_present' => $timestamp !== '',
        ]);
    }

    return $isValid;
}
