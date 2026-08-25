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
use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Common\Session\SessionWrapperFactory;

$ignoreAuth = true;
$sessionAllowWrite = true;
global $ignoreAuth;

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$globals = OEGlobalsBag::getInstance();
$authUserId = $session->get('authUserID');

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

if (!empty($authUserId)) {
    // Check if we're connecting to a specific patient
    if (!empty($_GET['patient_id'])) {
        // Generate the same room ID that would have been sent to the patient
        // This ensures the provider joins the exact same room as the patient
        $p_room = md5($_GET['patient_id'] . 'telehealth_room');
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
    $ismoderator = true;
    if (!is_array($details)) {
        die("Something went wrong with provider add email address in the address book * " . $authUserId);
    } elseif (empty($details['email'])) {
	die("Provider email is missing!");
    }
} elseif (!empty($_GET['moderator'])) {
    $ismoderator = true;
    $details['email'] = $_POST['email'];
    $details['fname'] = $_POST['fname'];
    $details['lname'] = $_POST['lname'];
    $p_room = $_POST['cellphone'];
} else {
    die("Something went wrong with provider add email address in the address book - " . $authUserId);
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
<body><div id="jaas-container"></div></body>
</html>
