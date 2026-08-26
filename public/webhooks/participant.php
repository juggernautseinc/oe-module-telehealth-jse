<?php

/**
 * 8x8 Webhook Endpoint for Participant Events
 *
 * @package OeTelehealth8x8Jitsi
 * @author OpenEMR
 * @link https://developer.8x8.com/jaas/docs/webhooks-events
 */

require_once dirname(__FILE__, 6) . "/globals.php";

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Logging\SystemLogger;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Controller\Provider;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;

// Create logger instance
$logger = new SystemLogger();

// Get the raw POST data
$rawData = file_get_contents("php://input");

// Verify webhook signature
$isValidSignature = verifyWebhookSignature($rawData, $logger);
if (!$isValidSignature) {
    $logger->error("Invalid webhook signature");
    http_response_code(401);
    exit('Unauthorized');
}

$event = json_decode($rawData, true);

// Log the received webhook event
$logger->debug("8x8 Webhook received", ['event' => $event]);

// Basic validation of the webhook data
if (empty($event) || !isset($event['event_type']) || !isset($event['event_data'])) {
    $logger->error("Invalid webhook payload received");
    http_response_code(400);
    exit('Invalid payload');
}

// Process the event
try {
    // Create provider controller to manage patient status
    $providerController = new Provider();

    // Handle different event types
    switch ($event['event_type']) {
        case 'participant-joined':
            // Check if this is a patient joining (not a provider)
            if (isset($event['event_data']['display_name']) &&
                isset($event['event_data']['room_name'])) {

                $displayName = $event['event_data']['display_name'];
                $roomName = $event['event_data']['room_name'];

                // Extract the actual room name (without the vpaas prefix)
                $roomNameParts = explode('/', $roomName);
                $actualRoom = end($roomNameParts);

                // Check if this is a patient (providers typically have staff/doctor in their name)
                // This logic may need to be adjusted based on your naming conventions
                if (!stripos($displayName, 'staff') && !stripos($displayName, 'doctor') &&
                    !stripos($displayName, 'provider') && !stripos($displayName, 'physician')) {

                    // Update the patient status as present in the room
                    $providerController->updatePatientPresence($actualRoom, $displayName, true);
                    $logger->debug("Patient joined telehealth room", [
                        'room' => $actualRoom,
                        'patient' => $displayName
                    ]);
                }
            }
            break;

        case 'participant-left':
            // Handle participant leaving the room
            if (isset($event['event_data']['display_name']) &&
                isset($event['event_data']['room_name'])) {

                $displayName = $event['event_data']['display_name'];
                $roomName = $event['event_data']['room_name'];

                // Extract the actual room name (without the vpaas prefix)
                $roomNameParts = explode('/', $roomName);
                $actualRoom = end($roomNameParts);

                // Check if this is a patient leaving
                if (!stripos($displayName, 'staff') && !stripos($displayName, 'doctor') &&
                    !stripos($displayName, 'provider') && !stripos($displayName, 'physician')) {

                    // Update the patient status as not present in the room
                    $providerController->updatePatientPresence($actualRoom, $displayName, false);
                    $logger->debug("Patient left telehealth room", [
                        'room' => $actualRoom,
                        'patient' => $displayName
                    ]);
                }
            }
            break;

        default:
            // Ignore other event types
            $logger->debug("Ignored webhook event type: " . $event['event_type']);
    }

    // Return success response
    http_response_code(200);
    echo json_encode(['status' => 'success']);

} catch (Exception $e) {
    // Log the error
    $logger->error("Error processing webhook", ['error' => $e->getMessage()]);

    // Return error response
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
}

/**
 * Verifies the webhook signature from 8x8
 * Based on: https://developer.8x8.com/jaas/docs/webhooks-signatures
 * 
 * @param string $payload The raw webhook payload
 * @param SystemLogger $logger Logger instance
 * @return bool Whether the signature is valid
 */
function verifyWebhookSignature($payload, $logger)
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $headers = array_change_key_case($headers ?: [], CASE_LOWER);
    $signature = (string) ($headers['x-webhook-signature'] ?? '');
    $timestamp = (string) ($headers['x-webhook-timestamp'] ?? '');

    // Fail closed: missing headers (H2/H3 — no Host-header localhost bypass).
    if ($signature === '' || $timestamp === '') {
        $logger->warning('Webhook signature or timestamp header missing');
        return false;
    }

    // Reject replayed / skewed events (M2): 5 minute window.
    if (!ctype_digit($timestamp) && !preg_match('/^\d+(\.\d+)?$/', $timestamp)) {
        $logger->warning('Webhook timestamp is not numeric');
        return false;
    }
    $skew = abs(time() - (int) $timestamp);
    if ($skew > 300) {
        $logger->warning('Webhook timestamp outside allowed skew window', [
            'skew_seconds' => $skew,
        ]);
        return false;
    }

    $moduleSettings = new ModuleSettings();
    $webhookSecret = trim((string) $moduleSettings->getWebhookSecret());

    if ($webhookSecret === '') {
        $logger->error('Webhook secret not configured; rejecting request (fail closed)');
        return false;
    }

    // Optional local-only bypass via server env (never HTTP_HOST).
    $appEnv = strtolower(trim((string) (getenv('OE_TELEHEALTH_WEBHOOK_DEV_BYPASS') ?: '')));
    if ($appEnv === '1' || $appEnv === 'true') {
        $logger->warning('Webhook signature bypass enabled via OE_TELEHEALTH_WEBHOOK_DEV_BYPASS');
        return true;
    }

    $signatureBaseString = $timestamp . '.' . $payload;
    $expectedSignature = hash_hmac('sha256', $signatureBaseString, $webhookSecret);
    $isValid = hash_equals($expectedSignature, $signature);

    if (!$isValid) {
        // Do not log expected HMAC (M3).
        $logger->error('Webhook signature verification failed', [
            'received_present' => $signature !== '',
            'timestamp_present' => $timestamp !== '',
        ]);
    }

    return $isValid;
}
