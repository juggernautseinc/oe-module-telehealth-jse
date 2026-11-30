<?php

/**
 * Background service entry for daily telehealth license refresh from MHDC.
 *
 * Registered in background_services as:
 *   name: Telehealth_License_Refresh
 *   function: start_TelehealthLicenseRefresh
 *   require_once: /interface/modules/custom_modules/oe-module-telehealth-jse/scripts/license_refresh_background.php
 *   execute_interval: 1440 (minutes)
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthLicenseException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\LicenseService;

/**
 * OpenEMR background_services dispatcher entry point.
 */
function start_TelehealthLicenseRefresh(): void
{
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (is_readable($autoload)) {
        require_once $autoload;
    }

    try {
        $service = new LicenseService();
        $view = $service->refreshLicenseStatus();
        error_log(
            'Telehealth license background refresh: status='
            . ($view['status'] ?? 'unknown')
            . ' allowed=' . (!empty($view['allowed']) ? '1' : '0')
        );
    } catch (TelehealthLicenseException $e) {
        error_log('Telehealth license background refresh failed: ' . $e->getMessage());
    } catch (Throwable $e) {
        error_log('Telehealth license background refresh unexpected error: ' . $e->getMessage());
    }
}
