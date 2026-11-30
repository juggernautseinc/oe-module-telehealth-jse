<?php

/**
 * Module Manager configuration entry (gear icon).
 * Loads the in-module settings UI (license paywall + telehealth options).
 *
 * @package OpenEMR
 * @author  Sherwin Gaddis <sherwingaddis@gmail.com>
 */

$sessionAllowWrite = true;
require_once dirname(__DIR__, 3) . '/globals.php';

use OpenEMR\Core\OEGlobalsBag;

$module_config = 1;
$webroot = (string) (OEGlobalsBag::getInstance()->get('webroot') ?? '');
$settingsUrl = $webroot
    . '/interface/modules/custom_modules/oe-module-telehealth-jse/public/settings.php?module_config=1';
?>
<div id="oe-telehealth-8x8-config" style="min-height:70vh;width:100%;">
    <iframe
        src="<?php echo attr($settingsUrl); ?>"
        title="<?php echo xla('Telehealth Settings'); ?>"
        style="border:none;min-height:70vh;height:100%;width:100%;"
        referrerpolicy="no-referrer-when-downgrade"
        allow="payment *; clipboard-write *"
    ></iframe>
</div>
