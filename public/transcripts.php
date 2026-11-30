<?php

/*
 * @package OpenEMR
 *
 * List and download telehealth transcripts captured from JaaS.
 */

require_once dirname(__DIR__, 4) . '/globals.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\TranscriptionService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;
use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Common\Twig\TwigContainer;

if (!AclMain::aclCheckCore('admin', 'super')) {
    AccessDeniedHelper::denyWithTemplate(
        'ACL check failed for telehealth transcripts',
        xl('Telehealth Transcripts')
    );
}

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$settings = new ModuleSettings();
$service = new TranscriptionService($settings);
$action = (string) ($_GET['action'] ?? 'list');

if ($action === 'download') {
    $id = (int) ($_GET['id'] ?? 0);
    $transcript = $id > 0 ? $service->getTranscript($id) : null;
    $path = $transcript ? $service->resolveLocalPath($transcript) : null;
    if ($transcript === null || $path === null) {
        http_response_code(404);
        echo xlt('Transcript file not found.');
        exit;
    }

    $fileName = (string) ($transcript['file_name'] ?? basename($path));
    $mime = (string) ($transcript['mime_type'] ?? 'text/plain');
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($path));
    header('Content-Disposition: attachment; filename="' . basename($fileName) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

if ($action === 'view') {
    $id = (int) ($_GET['id'] ?? 0);
    $transcript = $id > 0 ? $service->getTranscript($id) : null;
    $path = $transcript ? $service->resolveLocalPath($transcript) : null;
    if ($transcript === null || $path === null) {
        http_response_code(404);
        echo xlt('Transcript file not found.');
        exit;
    }
    $mime = (string) ($transcript['mime_type'] ?? 'text/plain');
    $body = (string) file_get_contents($path);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    if (str_contains($mime, 'json')) {
        $decoded = json_decode($body, true);
        echo is_array($decoded)
            ? (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            : $body;
    } else {
        echo $body;
    }
    exit;
}

$twigContainer = new TwigContainer(dirname(__DIR__) . '/templates');
$twig = $twigContainer->getTwig();

$errorMessage = '';
$transcripts = [];
try {
    $transcripts = $service->listTranscripts();
} catch (Throwable $e) {
    $errorMessage = xl('Transcript tables are missing. Run the module SQL upgrade (1.7.0).');
}

echo $twig->render('transcripts.html.twig', [
    'transcripts' => $transcripts,
    'transcription_enabled' => $settings->isTranscriptionEnabled(),
    'error_message' => $errorMessage,
    'csrf_token' => CsrfUtils::collectCsrfToken($session),
]);
