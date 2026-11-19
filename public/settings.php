<?php

/*
 * @package OpenEMR
 *
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023.
 * @license "All rights reserved"
 */

require_once dirname(__DIR__, 4) . '/globals.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthLicenseException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\RedirectAllowlist;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\PublicBaseUrl;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\LicenseService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\ProviderAccessService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;
use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\OEGlobalsBag;

if (!AclMain::aclCheckCore('admin', 'super')) {
    AccessDeniedHelper::denyWithTemplate(
        'ACL check failed for admin/super: Telehealth Settings',
        xl('Telehealth Settings')
    );
}

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$settings = new ModuleSettings();
$licenseService = new LicenseService($settings);
$errorMessage = '';
$successMessage = '';

$webroot = (string) OEGlobalsBag::getInstance()->get('webroot');
// Derive folder name from install path (not a hardcoded module directory string).
$moduleDirName = basename(dirname(__DIR__));
$modulePublicPath = $webroot . '/interface/modules/custom_modules/' . $moduleDirName . '/public';

// Stripe Checkout requires absolute https/http return URLs (not webroot-relative paths).
$baseUrl = PublicBaseUrl::resolve();
$modulePublic = $baseUrl . $modulePublicPath;
$successUrl = $modulePublic . '/license_success.php';
$cancelUrl = $modulePublic . '/license_cancel.php';
$settingsReturnUrl = $modulePublic . '/settings.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token_form'] ?? ($_POST['token'] ?? '');
    if (!CsrfUtils::verifyCsrfToken($csrfToken, $session)) {
        CsrfUtils::csrfNotVerified();
    }

    $action = trim((string) ($_POST['license_action'] ?? 'save_settings'));

    try {
        if ($action === 'start_checkout') {
            $checkoutUrl = $licenseService->startCheckout(
                (string) ($_POST['billing_email'] ?? ''),
                (string) ($_POST['clinic_name'] ?? ''),
                $successUrl,
                $cancelUrl
            );
            if (!RedirectAllowlist::isAllowed($checkoutUrl)) {
                throw new TelehealthLicenseException('Checkout URL host is not allowed.');
            }
            header('Location: ' . $checkoutUrl);
            exit;
        }

        if ($action === 'refresh_status') {
            $licenseService->refreshLicenseStatus();
            $successMessage = xlt('License status refreshed.');
        } elseif ($action === 'save_providers') {
            $providerAccess = new ProviderAccessService();
            $enabledIds = $_POST['telehealth_provider_ids'] ?? [];
            if (!is_array($enabledIds)) {
                $enabledIds = [];
            }
            $count = $providerAccess->saveEnabledProviders($enabledIds);
            try {
                $licenseService->syncProviderSeats();
                $successMessage = xlt('Telehealth provider seats saved. Billing quantity updates on the next invoice (no immediate charge).')
                    . ' ' . text((string) $count) . ' ' . xlt('provider seat(s) enabled.');
            } catch (\Throwable $e) {
                $successMessage = xlt('Telehealth provider seats saved locally.')
                    . ' ' . xlt('Could not sync billing quantity yet — click Refresh status after the license service is available.');
                error_log('telehealth seat sync failed: ' . $e->getMessage());
            }
        } elseif ($action === 'billing_portal') {
            $portalUrl = $licenseService->createBillingPortalUrl($settingsReturnUrl);
            if (!RedirectAllowlist::isAllowed($portalUrl)) {
                throw new TelehealthLicenseException('Billing portal URL host is not allowed.');
            }
            header('Location: ' . $portalUrl);
            exit;
        } else {
            $appId = trim((string) ($_POST['jaas_app_id'] ?? ''));
            $apiKey = trim((string) ($_POST['jaas_api_key'] ?? ''));
            $privateKey = trim((string) ($_POST['jaas_private_key'] ?? ''));
            $webhookSecret = trim((string) ($_POST['webhook_secret'] ?? ''));
            $recordingEnabledPosted = isset($_POST['recording_enabled']);
            $transcriptionEnabledPosted = isset($_POST['transcription_enabled']);

            $appIdForSave = $appId === '' ? null : $appId;
            $apiKeyForSave = $apiKey === '' ? null : $apiKey;
            $privateKeyForSave = $privateKey === '' ? null : $privateKey;
            $webhookSecretForSave = $webhookSecret === '' ? null : $webhookSecret;

            $hasCredentialUpdate = !(
                $appIdForSave === null
                && $apiKeyForSave === null
                && $privateKeyForSave === null
                && $webhookSecretForSave === null
            );

            $savedRecording = $settings->saveRecordingEnabled($recordingEnabledPosted);
            $savedTranscription = $settings->saveTranscriptionEnabled($transcriptionEnabledPosted);
            $savedCredentials = true;
            if ($hasCredentialUpdate) {
                $savedCredentials = $settings->saveJaasCredentials(
                    $appIdForSave,
                    $apiKeyForSave,
                    $privateKeyForSave,
                    $webhookSecretForSave
                );
            }

            if ($savedRecording && $savedTranscription && $savedCredentials) {
                $successMessage = xlt('Telehealth settings saved.');
            } else {
                $errorMessage = xlt('Unable to save telehealth settings. Verify values and try again.');
            }
        }
    } catch (TelehealthLicenseException $e) {
        $errorMessage = $e->getMessage();
    } catch (\Throwable $e) {
        $errorMessage = xlt('Unexpected error while processing telehealth settings.');
        error_log('telehealth settings error: ' . $e->getMessage());
    }
}

// Best-effort MHDC sync so trial countdown is fresh when opening config.
$license = $licenseService->maybeRefreshOnPageLoad();
$showLocalCredentials = $settings->getCredentialMode() === 'local'
    || getenv('OE_TELEHEALTH_SHOW_LOCAL_CREDENTIALS') === '1';

$providerAccess = new ProviderAccessService();
$providerList = $providerAccess->listAuthorizedProviders();
$enabledSeatCount = $providerAccess->getEnabledSeatCount();
$billingSeatQuantity = $providerAccess->getBillingSeatQuantity();

$twigContainer = new TwigContainer(dirname(__DIR__) . '/templates');
$twig = $twigContainer->getTwig();

echo $twig->render('settings.html.twig', [
    'error_message' => $errorMessage,
    'success_message' => $successMessage,
    'current_app_id' => $settings->getJaasAppId(),
    'api_key_configured' => $settings->getJaasApiKey() !== '',
    'private_key_configured' => $settings->getJaasPrivateKey() !== '',
    'webhook_secret_configured' => $settings->getWebhookSecret() !== '',
    'recording_enabled' => $settings->isRecordingEnabled(),
    'recording_webhook_url' => $baseUrl . $modulePublicPath . '/webhooks/recording.php',
    'transcription_enabled' => $settings->isTranscriptionEnabled(),
    'transcription_webhook_url' => $baseUrl . $modulePublicPath . '/webhooks/transcription.php',
    'environment_overrides' => $settings->hasEnvironmentOverrides(),
    'csrf_token' => CsrfUtils::collectCsrfToken($session),
    'post_action' => 'settings.php',
    'license' => $license,
    'show_local_credentials' => $showLocalCredentials,
    'providers' => $providerList,
    'enabled_seat_count' => $enabledSeatCount,
    'billing_seat_quantity' => $billingSeatQuantity,
    'seat_unit_price' => ProviderAccessService::SEAT_UNIT_PRICE,
    'seat_estimate_total' => number_format(
        $billingSeatQuantity * ProviderAccessService::SEAT_UNIT_PRICE,
        2,
        '.',
        ''
    ),
]);
