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
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\WebhookSignatureVerifier;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\RecordingService;
use OpenEMR\Common\Logging\SystemLogger;

header('Content-Type: application/json');

$logger = new SystemLogger();
$payload = file_get_contents('php://input') ?: '';

try {
    $verifier = new WebhookSignatureVerifier(null, $logger);
    if (!$verifier->verify($payload)) {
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
