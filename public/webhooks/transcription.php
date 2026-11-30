<?php

/**
 * JaaS transcription webhook endpoint.
 * Configure this URL in the 8x8 console for TRANSCRIPTION_UPLOADED events.
 */

$ignoreAuth = true;
$sessionAllowWrite = true;

require_once dirname(__FILE__, 6) . '/globals.php';
require_once dirname(__FILE__, 3) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthTranscriptionException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\WebhookSignatureVerifier;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\TranscriptionService;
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
    $logger->debug('Telehealth transcription webhook received', [
        'eventType' => $eventType,
        'sessionId' => $event['sessionId'] ?? null,
    ]);

    if ($eventType === 'TRANSCRIPTION_UPLOADED') {
        $service = new TranscriptionService();
        $record = $service->handleTranscriptionUploaded($event);
        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'transcript_id' => $record['id'] ?? null,
            'download_status' => $record['status'] ?? null,
            'document_id' => $record['document_id'] ?? null,
        ]);
        exit;
    }

    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'eventType' => $eventType]);
} catch (TelehealthTranscriptionException $e) {
    $logger->error('Telehealth transcription webhook business error', ['error' => $e->getMessage()]);
    http_response_code(422);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    $logger->error('Telehealth transcription webhook failed', ['error' => $e->getMessage()]);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
}
