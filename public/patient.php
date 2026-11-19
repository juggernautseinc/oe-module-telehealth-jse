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
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\LicenseService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\PatientInviteService;

// Soft paywall first so unpaid installs fail closed without loading meeting dependencies.
$licenseService = new LicenseService();
if (!$licenseService->isMeetingAllowed()) {
    http_response_code(403);
    die(text(xl('This telehealth session is unavailable. The clinic subscription is inactive or the trial has ended.')));
}

$room = trim((string) ($_GET['q'] ?? ''));
$inviteService = new PatientInviteService();

// H1/M4: only mint JWT for known, correctly formatted room tokens (not arbitrary q=).
if ($room === '' || !$inviteService->isValidRoomTokenFormat($room) || !$inviteService->isKnownRoomToken($room) || $inviteService->isRoomExpired($room)) {
    http_response_code(404);
    die(text(xl('This telehealth meeting link is invalid or has expired.')));
}

header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

// Simple file-based rate limit on join attempts (M4) — best-effort application layer.
$rateDir = rtrim((string) ($GLOBALS['OE_SITE_DIR'] ?? sys_get_temp_dir()), '/') . '/telehealth_join_rate';
if (!is_dir($rateDir)) {
    @mkdir($rateDir, 0700, true);
}
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$rateKey = $rateDir . '/' . hash('sha256', $ip);
$now = time();
$window = 60;
$maxHits = 30;
$hits = [];
if (is_readable($rateKey)) {
    $rawHits = @file_get_contents($rateKey);
    $decoded = json_decode((string) $rawHits, true);
    if (is_array($decoded)) {
        $hits = array_values(array_filter($decoded, static fn($t) => is_int($t) && ($now - $t) < $window));
    }
}
if (count($hits) >= $maxHits) {
    http_response_code(429);
    die(text(xl('Too many join attempts. Please wait a moment and try again.')));
}
$hits[] = $now;
@file_put_contents($rateKey, json_encode($hits), LOCK_EX);

try {
    $token = new JavaWebToken();
} catch (\Throwable $e) {
    error_log('Telehealth JWT init failed: ' . $e->getMessage());
    die(text(xl('Unable to start telehealth session. Hosted credentials may be missing or the license service is unreachable.')));
}

// Do not pull session patient demographics for unauthenticated join (privacy).
$username = 'Patient';
$email = '';

try {
    $jwt = $token->buildToken($email, $username, false, $room);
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
