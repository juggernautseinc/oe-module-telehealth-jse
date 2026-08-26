<?php

/**
 * Batch invite/presence status for Flow Board camera icons.
 * GET ?pids=1,2,3
 *
 * @package OeTelehealth8x8Jitsi
 */

require_once dirname(__FILE__, 6) . '/globals.php';
require_once dirname(__FILE__, 3) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Controller\Provider;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\LicenseService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\PatientInviteService;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Logging\SystemLogger;

header('Content-Type: application/json; charset=utf-8');
$logger = new SystemLogger();

if (!AclMain::aclCheckCore('patients', 'appt') && !AclMain::aclCheckCore('admin', 'super')) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

if (!(new LicenseService())->isMeetingAllowed()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Telehealth subscription inactive']);
    exit;
}

$raw = (string) ($_GET['pids'] ?? '');
$parts = array_filter(array_map('trim', explode(',', $raw)), static fn($v) => $v !== '');
$pids = [];
foreach ($parts as $p) {
    $id = (int) $p;
    if ($id > 0) {
        $pids[$id] = $id;
    }
}
$pids = array_values($pids);
if (count($pids) > 200) {
    $pids = array_slice($pids, 0, 200);
}

$inviteService = new PatientInviteService();
$provider = new Provider();
$out = [];

try {
    foreach ($pids as $pid) {
        $localRoom = $inviteService->buildLocalRoomId($pid);
        $invite = $inviteService->getInviteStatus($pid, $localRoom);
        $presence = $provider->getPatientPresenceStatus($localRoom);
        $waiting = is_array($presence) && (int) ($presence['is_present'] ?? 0) === 1;
        $out[(string) $pid] = [
            'pid' => $pid,
            'local_room' => $localRoom,
            'invite' => $invite,
            'patient_waiting' => $waiting,
        ];
    }

    echo json_encode([
        'status' => 'success',
        'patients' => $out,
        'timestamp' => date('Y-m-d H:i:s'),
    ]);
} catch (Throwable $e) {
    $logger->error('invite_status_batch error', ['error' => $e->getMessage()]);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Internal server error']);
}
