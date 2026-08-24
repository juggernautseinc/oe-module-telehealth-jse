<?php

/*
 * @package OpenEMR
 *
 * List and download telehealth recordings captured from JaaS.
 */

require_once dirname(__DIR__, 4) . '/globals.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\RecordingService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;
use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Common\Twig\TwigContainer;

if (!AclMain::aclCheckCore('patients', 'docs') && !AclMain::aclCheckCore('admin', 'super')) {
    AccessDeniedHelper::denyWithTemplate(
        'ACL check failed for telehealth recordings',
        xl('Telehealth Recordings')
    );
}

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$settings = new ModuleSettings();
$service = new RecordingService($settings);
$action = (string) ($_GET['action'] ?? 'list');

if ($action === 'download') {
    $id = (int) ($_GET['id'] ?? 0);
    $recording = $id > 0 ? $service->getRecording($id) : null;
    $path = $recording ? $service->resolveLocalPath($recording) : null;
    if ($recording === null || $path === null) {
        http_response_code(404);
        echo xlt('Recording file not found.');
        exit;
    }

    $fileName = (string) ($recording['file_name'] ?? basename($path));
    $mime = (string) ($recording['mime_type'] ?? 'application/octet-stream');
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($path));
    header('Content-Disposition: attachment; filename="' . basename($fileName) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

$twigContainer = new TwigContainer(dirname(__DIR__) . '/templates');
$twig = $twigContainer->getTwig();

$errorMessage = '';
$recordings = [];
try {
    $recordings = $service->listRecordings();
} catch (Throwable $e) {
    $errorMessage = xl('Recording tables are missing. Run the module SQL upgrade (1.2.0) or apply sql/manual_1_2_0_schema_fix.sql.');
}

echo $twig->render('recordings.html.twig', [
    'recordings' => $recordings,
    'recording_enabled' => $settings->isRecordingEnabled(),
    'error_message' => $errorMessage,
    'csrf_token' => CsrfUtils::collectCsrfToken($session),
]);
