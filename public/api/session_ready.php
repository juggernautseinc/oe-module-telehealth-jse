<?php

/**
 * Telehealth session readiness API (arrived + active encounter).
 *
 * GET ?pid=123&pc_eid=11
 *
 * @package OeTelehealth8x8Jitsi
 */

require_once dirname(__FILE__, 6) . '/globals.php';
require_once dirname(__FILE__, 3) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\ProviderAccessService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\SessionStartGateService;
use OpenEMR\Common\Acl\AclMain;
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

if (empty($session->get('authUserID'))) {
    $respond(401, ['status' => 'error', 'message' => xl('Unauthorized')]);
}

if (!AclMain::aclCheckCore('patients', 'appt') && !AclMain::aclCheckCore('admin', 'super')) {
    $respond(401, ['status' => 'error', 'message' => xl('Unauthorized')]);
}

$providerAccess = new ProviderAccessService();
if (!$providerAccess->canStartMeeting((int) $session->get('authUserID'))) {
    $respond(403, [
        'status' => 'error',
        'message' => $providerAccess->getLaunchDeniedMessage(),
        'ok' => false,
    ]);
}

$pid = (int) ($_GET['pid'] ?? ($_POST['pid'] ?? 0));
$pcEid = (int) ($_GET['pc_eid'] ?? ($_POST['pc_eid'] ?? 0));
if ($pid <= 0) {
    $respond(422, ['status' => 'error', 'message' => xl('pid is required'), 'ok' => false]);
}

try {
    $gate = new SessionStartGateService();
    $eval = $gate->evaluate($pid, $pcEid > 0 ? $pcEid : null);
    $respond(200, array_merge(['status' => 'success'], $eval));
} catch (Throwable $e) {
    $logger->error('Telehealth session_ready failed', ['error' => $e->getMessage()]);
    $respond(500, ['status' => 'error', 'message' => xl('Internal server error'), 'ok' => false]);
}
