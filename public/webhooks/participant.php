<?php

/**
 * 8x8 webhook endpoint for participant join/leave (presence only for known rooms).
 */

$ignoreAuth = true;
$sessionAllowWrite = true;

require_once dirname(__FILE__, 6) . '/globals.php';
require_once dirname(__FILE__, 3) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Controller\Provider;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\WebhookSignatureVerifier;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\PatientInviteService;
use OpenEMR\Common\Logging\SystemLogger;

header('Content-Type: application/json; charset=utf-8');

$logger = new SystemLogger();
$rawData = file_get_contents('php://input') ?: '';

$verifier = new WebhookSignatureVerifier(null, $logger);
if (!$verifier->verify($rawData)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$event = json_decode($rawData, true);
if (!is_array($event)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid payload']);
    exit;
}

// Support both legacy and JaaS-shaped payloads.
$eventType = (string) ($event['event_type'] ?? $event['eventType'] ?? '');
$eventData = is_array($event['event_data'] ?? null) ? $event['event_data'] : $event;

try {
    $providerController = new Provider();
    $inviteService = new PatientInviteService();

    $roomName = (string) ($eventData['room_name'] ?? $eventData['roomName'] ?? $eventData['fqn'] ?? '');
    $roomNameParts = $roomName !== '' ? explode('/', $roomName) : [];
    $actualRoom = $roomNameParts ? (string) end($roomNameParts) : '';
    $isModerator = filter_var($eventData['moderator'] ?? $eventData['is_moderator'] ?? false, FILTER_VALIDATE_BOOLEAN);

    $normalized = strtolower(str_replace(['_', ' '], '-', $eventType));
    if (in_array($normalized, ['participant-joined', 'participantjoined', 'joined'], true)) {
        if ($actualRoom !== '' && $inviteService->isKnownRoomToken($actualRoom) && !$isModerator) {
            $displayName = (string) ($eventData['display_name'] ?? $eventData['displayName'] ?? 'Patient');
            $providerController->updatePatientPresence($actualRoom, $displayName, true);
            $logger->debug('Telehealth patient joined known room', ['room_prefix' => substr($actualRoom, 0, 8)]);
        }
    } elseif (in_array($normalized, ['participant-left', 'participantleft', 'left'], true)) {
        if ($actualRoom !== '' && $inviteService->isKnownRoomToken($actualRoom) && !$isModerator) {
            $displayName = (string) ($eventData['display_name'] ?? $eventData['displayName'] ?? 'Patient');
            $providerController->updatePatientPresence($actualRoom, $displayName, false);
            $logger->debug('Telehealth patient left known room', ['room_prefix' => substr($actualRoom, 0, 8)]);
        }
    } else {
        $logger->debug('Ignored telehealth participant webhook event', ['event_type' => $eventType]);
    }

    http_response_code(200);
    echo json_encode(['status' => 'success']);
} catch (Throwable $e) {
    $logger->error('Error processing participant webhook', ['error' => $e->getMessage()]);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
}
