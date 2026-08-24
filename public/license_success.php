<?php

/**
 * Stripe Checkout success return — sync license status from MHDC.
 *
 * @package OpenEMR
 */

require_once dirname(__DIR__, 4) . '/globals.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthLicenseException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\LicenseService;
use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\OEGlobalsBag;

if (!AclMain::aclCheckCore('admin', 'super')) {
    AccessDeniedHelper::denyWithTemplate(
        'ACL check failed for admin/super: Telehealth License',
        xl('Telehealth License')
    );
}

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$licenseService = new LicenseService();
$errorMessage = '';
$license = $licenseService->getLicenseViewModel();

// Best-effort sync; webhook may still be in flight so UI can refresh.
try {
    $license = $licenseService->refreshLicenseStatus();
} catch (TelehealthLicenseException $e) {
    $errorMessage = $e->getMessage();
} catch (\Throwable $e) {
    $errorMessage = xl('Unable to confirm subscription status yet. Use Refresh status in settings.');
}

$webroot = OEGlobalsBag::getInstance()->get('webroot');
$settingsUrl = $webroot . '/interface/modules/custom_modules/oe-telehealth-8x8-jitsi/public/settings.php';

$twig = (new TwigContainer(dirname(__DIR__) . '/templates'))->getTwig();
echo $twig->render('license_return.html.twig', [
    'mode' => 'success',
    'error_message' => $errorMessage,
    'license' => $license,
    'settings_url' => $settingsUrl,
    'csrf_token' => CsrfUtils::collectCsrfToken($session),
]);
