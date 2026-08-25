<?php

/*
 * @package OpenEMR
 *
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023.
 * @license "All rights reserved"
 */

$ignoreAuth = true;
// Set $sessionAllowWrite to true to prevent session concurrency issues during authorization related code
require_once dirname(__FILE__, 5) . '/globals.php';
require_once dirname(__FILE__, 2) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\JavaWebToken;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\BuildRoom;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\LicenseService;

// Soft paywall first so unpaid installs fail closed without loading meeting dependencies.
$licenseService = new LicenseService();
if (!$licenseService->isMeetingAllowed()) {
    http_response_code(403);
    die(text(xl('This telehealth session is unavailable. The clinic subscription is inactive or the trial has ended.')));
}

$room = $_GET['q'] ?? '';

$patient = new BuildRoom();
try {
    $token = new JavaWebToken();
} catch (\Throwable $e) {
    error_log('Telehealth JWT init failed: ' . $e->getMessage());
    die(text(xl('Unable to start telehealth session. Hosted credentials may be missing or the license service is unreachable.')));
}
$details = $patient->getPatientInfo();

$username = "Enter Name Here";

try {
    $jwt = $token->buildToken($details['email'] ?? '', $username, false, $room);
    $appId = $token->getAppId();
    $meetingRoom = $token->getResolvedRoom($room);
} catch (\Throwable $e) {
    error_log('Telehealth JWT mint failed: ' . $e->getMessage());
    die(text(xl('Unable to start telehealth session. Hosted credentials may be missing or the license service is unreachable.')));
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
<body><div id="jaas-container" ></div></body>
</html>
