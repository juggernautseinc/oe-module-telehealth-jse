<?php

/**
 * Telehealth invite queue/status API for Flow Board and dashboard.
 *
 * GET  ?pid=123                 -> invite + presence status
 * POST pid=123&csrf_token_form= -> queue invite if needed
 *
 * @package OeTelehealth8x8Jitsi
 */

require_once dirname(__FILE__, 6) . '/globals.php';
require_once dirname(__FILE__, 3) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Controller\Provider;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthPatientInviteException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\LicenseService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\PatientInviteService;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Common\Session\SessionWrapperFactory;

header('Content-Type: application/json; charset=utf-8');

$logger = new SystemLogger();
$session = SessionWrapperFactory::getInstance()->getActiveSession();

$respond = static function (int $code, array $payload): void {
    http_response_code($code);
    echo json_encode($payload);
    exit;
};

if (!AclMain::aclCheckCore('patients', 'appt') && !AclMain::aclCheckCore('admin', 'super')) {
    $respond(401, ['status' => 'error', 'message' => xl('Unauthorized')]);
}

$license = new LicenseService();
if (!$license->isMeetingAllowed()) {
    $respond(403, [
        'status' => 'error',
        'message' => xl('Telehealth subscription is inactive or trial has ended.'),
    ]);
}

$inviteService = new PatientInviteService();
$providerController = new Provider();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    if ($method === 'GET') {
        $pid = (int) ($_GET['pid'] ?? 0);
        if ($pid <= 0) {
            $respond(422, ['status' => 'error', 'message' => xl('pid is required')]);
        }

        $localRoom = $inviteService->buildLocalRoomId($pid);
        $invite = $inviteService->getInviteStatus($pid, $localRoom);
        $presence = $providerController->getPatientPresenceStatus($localRoom);
        // Also match hosted namespaced room presence if stored under resolved room later
        $waiting = is_array($presence) && (int) ($presence['is_present'] ?? 0) === 1;

        $respond(200, [
            'status' => 'success',
            'pid' => $pid,
            'local_room' => $localRoom,
            'invite' => $invite,
            'patient_waiting' => $waiting,
            'presence' => $presence,
        ]);
    }

    if ($method === 'POST') {
        $csrf = (string) ($_POST['csrf_token_form'] ?? ($_POST['token'] ?? ''));
        if (!CsrfUtils::verifyCsrfToken($csrf, $session)) {
            $respond(403, ['status' => 'error', 'message' => xl('CSRF validation failed')]);
        }

        $pid = (int) ($_POST['pid'] ?? 0);
        if ($pid <= 0) {
            $respond(422, ['status' => 'error', 'message' => xl('pid is required')]);
        }

        $result = $inviteService->queueInviteIfNeeded($pid);
        $presence = $providerController->getPatientPresenceStatus($inviteService->buildLocalRoomId($pid));
        $waiting = is_array($presence) && (int) ($presence['is_present'] ?? 0) === 1;
        $invite = $result['status'];
        $recipient = (string) ($result['recipient'] ?? $invite['recipient'] ?? '');

        if (!empty($result['queued_now'])) {
            if (!empty($invite['sent'])) {
                $message = xl('Telehealth meeting link was emailed to the patient.');
            } else {
                $message = xl('Telehealth invite was placed in the email queue and will send shortly.');
            }
            if ($recipient !== '') {
                $message .= ' (' . $recipient . ')';
            }
        } elseif (!empty($invite['sent'])) {
            $message = xl('Telehealth invite was already sent for this meeting.');
            if ($recipient !== '') {
                $message .= ' (' . $recipient . ')';
            }
        } else {
            $message = xl('Telehealth invite was already queued for this meeting.');
        }

        $respond(200, [
            'status' => 'success',
            'pid' => $pid,
            'queued_now' => $result['queued_now'],
            'invite' => $invite,
            'join_url' => $result['join_url'],
            'patient_waiting' => $waiting,
            'message' => $message,
        ]);
    }

    $respond(405, ['status' => 'error', 'message' => xl('Method not allowed')]);
} catch (TelehealthPatientInviteException $e) {
    $respond(400, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    $logger->error('Telehealth invite API error', ['error' => $e->getMessage()]);
    $respond(500, ['status' => 'error', 'message' => xl('Internal server error')]);
}
