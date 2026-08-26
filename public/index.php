<?php

/*
 * @package OpenEMR
 *
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023.
 * @license "All rights reserved"
 */


require_once dirname(__FILE__, 5) . "/globals.php";
require_once dirname(__FILE__, 2) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\JavaWebToken;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\BuildProviderProfile;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\BuildRoom;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\TextPatientMeetingLink;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Controller\Provider;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\LicenseService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\PatientInviteService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthPatientInviteException;
use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Common\Session\SessionWrapperFactory;

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$globals = OEGlobalsBag::getInstance();
$authUserId = $session->get('authUserID');

// Provider meeting launch requires an authenticated OpenEMR session (C1).
if (empty($authUserId)) {
    http_response_code(401);
    die(text(xl('You must be logged in to start a telehealth meeting.')));
}

$licenseService = new LicenseService();
if (!$licenseService->isMeetingAllowed()) {
    $settingsPath = $globals->get('webroot')
        . '/interface/modules/custom_modules/oe-telehealth-8x8-jitsi/public/settings.php';
    die(text(xl('Telehealth subscription is inactive or trial has ended. An administrator must start or renew the subscription in 8x8 Telehealth Settings.'))
        . ' <a href="' . attr($settingsPath) . '">' . text(xl('Open settings')) . '</a>');
}

$room = new BuildRoom();
try {
    $token = new JavaWebToken();
} catch (\Throwable $e) {
    error_log('Telehealth JWT init failed: ' . $e->getMessage());
    die(text(xl('Unable to start telehealth session. Hosted credentials may be missing or the license service is unreachable. Ask an administrator to check 8x8 Telehealth Settings.')));
}

// Build JWT before reading appId/room (hosted mode fills these from MHDC mint).
// Deferred until after $details/$p_room are known.
$details = [];

$inviteService = new PatientInviteService();
$patientInvite = null;
$patientIdForInvite = 0;
$ismoderator = true;

// Check if we're connecting to a specific patient
if (!empty($_GET['patient_id'])) {
    $patientIdForInvite = (int) $_GET['patient_id'];
    // Hard stop: trusted/direct email (or standard email) must exist before launch.
    try {
        $patientInvite = $inviteService->requireInviteEmail($patientIdForInvite);
    } catch (TelehealthPatientInviteException $e) {
        http_response_code(400);
        die(text($e->getMessage()));
    }

    // Random DB-backed room token shared with the patient invite link (H1).
    $p_room = $inviteService->getOrCreateRoomToken($patientIdForInvite);
} else {
    // If no specific patient is specified, use the old behavior
    // Check if there are any active rooms with patients waiting
    $providerController = new Provider();
    $activeRooms = $providerController->getAllActiveRoomsWithPresence();

    if (!empty($activeRooms) && isset($activeRooms[0]['room_id']) && $activeRooms[0]['is_present'] == 1) {
        // Use the most recent room where a patient is waiting
        $p_room = $activeRooms[0]['room_id'];
    } else {
        // No active rooms with patients, create a new room
        $p_room = $room->createMeetingId();
    }
}

$fetchProvider = new BuildProviderProfile();
$details = $fetchProvider->providerFetchDetails();
if (!is_array($details)) {
    error_log('Telehealth provider profile missing for authUserID=' . $authUserId);
    http_response_code(500);
    die(text(xl('Unable to start telehealth. Add your email address in the address book and try again.')));
}
if (empty($details['email'])) {
    http_response_code(400);
    die(text(xl('Provider email is missing. Add your email address in the address book before starting telehealth.')));
}

$username = $details['fname'] . " " . $details['lname'];
$email = $details['email'];

if (!empty($_POST['cellphone'])) {
    echo text("Sending text message to patient");
    $contactPatient = new TextPatientMeetingLink($_POST['cellphone']);
    $contactPatient->textLink();
}

try {
    $jwt = $token->buildToken($email, $username, $ismoderator, $p_room);
    $appId = $token->getAppId();
    $meetingRoom = $token->getResolvedRoom($p_room);
} catch (\Throwable $e) {
    error_log('Telehealth JWT mint failed: ' . $e->getMessage());
    die(text(xl('Unable to start telehealth session. Hosted credentials may be missing or the license service is unreachable. Ask an administrator to check 8x8 Telehealth Settings.')));
}

// Queue patient invite only if not already queued/sent for this patient+meeting.
$inviteQueuedNotice = '';
if (is_array($patientInvite) && $patientIdForInvite > 0) {
    try {
        $inviteResult = $inviteService->queueInviteIfNeeded($patientIdForInvite, $meetingRoom);
        if (!empty($inviteResult['queued_now'])) {
            $inviteQueuedNotice = xl('Telehealth invite was placed in the email queue for') . ' ' . $patientInvite['invite_email'];
            error_log('Telehealth invite queued for pid=' . $patientIdForInvite . ' to=' . $patientInvite['invite_email']);
        } else {
            $st = $inviteResult['status'] ?? [];
            $when = (string) ($st['datetime_queued'] ?? '');
            $state = !empty($st['sent']) ? xl('sent') : xl('already queued');
            $inviteQueuedNotice = xl('Telehealth invite was') . ' ' . $state
                . ($when !== '' ? (' (' . $when . ')') : '')
                . ' — ' . xl('not sending again');
        }
    } catch (TelehealthPatientInviteException $e) {
        http_response_code(400);
        die(text($e->getMessage()));
    } catch (\Throwable $e) {
        error_log('Telehealth invite queue failed: ' . $e->getMessage());
        http_response_code(500);
        die(text(xl('Unable to queue the patient telehealth email invite. Check SMTP/email queue configuration.')));
    }
}

?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, user-scalable=no, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>8x8 Jitsi</title>
    <script src='https://8x8.vc/<?php echo attr($appId); ?>/external_api.js' async></script>
    <style>html, body, #jaas-container { height: 100%; }</style>
    <script type="text/javascript">
	window.onload = () => {
	    const api = new JitsiMeetExternalAPI("8x8.vc", {
		roomName: "<?php echo attr($appId); ?>/<?php echo attr($meetingRoom); ?>",
		parentNode: document.querySelector('#jaas-container'),
		jwt: <?php echo js_escape($jwt); ?>
	    });
	}
    </script>
</head>
<body>
<?php if (!empty($inviteQueuedNotice)) { ?>
<div style="position:fixed;z-index:9999;top:0;left:0;right:0;background:#198754;color:#fff;padding:8px 12px;font:14px/1.4 system-ui,sans-serif;">
    <?php echo text($inviteQueuedNotice); ?>
</div>
<div style="height:40px;"></div>
<?php } ?>
<div id="jaas-container"></div>
</body>
</html>
