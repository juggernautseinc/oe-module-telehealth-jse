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
    $signature = $headers['x-webhook-signature'] ?? '';
    $timestamp = $headers['x-webhook-timestamp'] ?? '';

    if ($signature === '' || $timestamp === '') {
        if (!empty($_SERVER['HTTP_HOST']) && str_contains((string) $_SERVER['HTTP_HOST'], 'localhost')) {
            $logger->warning('Bypassing recording webhook signature check in development environment');
            return true;
        }
        return false;
    }

    $moduleSettings = new ModuleSettings();
    $webhookSecret = $moduleSettings->getWebhookSecret();
    if ($webhookSecret === '') {
        $logger->warning('Webhook secret not configured, skipping recording signature verification');
        return true;
    }

    $expectedSignature = hash_hmac('sha256', $timestamp . '.' . $payload, $webhookSecret);
    return hash_equals($expectedSignature, $signature);
}
