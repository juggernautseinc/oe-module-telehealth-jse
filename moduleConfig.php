<?php

/**
 * Module Manager configuration entry (gear icon).
 * Loads the in-module settings UI (license paywall + telehealth options).
 *
 * @package OpenEMR
 * @author  Sherwin Gaddis <sherwingaddis@gmail.com>
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../../../globals.php';

$module_config = 1;
$settingsUrl = $GLOBALS['webroot']
    . '/interface/modules/custom_modules/oe-telehealth-8x8-jitsi/public/settings.php?module_config=1';
?>
<div id="oe-telehealth-8x8-config" style="height:100vh;width:100%;">
    <iframe
        src="<?php echo attr($settingsUrl); ?>"
        title="<?php echo xla('8x8 Telehealth Settings'); ?>"
        style="border:none;height:100%;width:100%;"
    ></iframe>
</div>
