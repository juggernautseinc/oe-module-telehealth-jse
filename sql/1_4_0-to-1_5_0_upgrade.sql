-- Daily MHDC license status refresh (paywall fail-closed hardening).
-- Interval is minutes: 1440 = once per day.

#IfNotRow background_services name Telehealth_License_Refresh
INSERT INTO `background_services` (
    `name`,
    `title`,
    `active`,
    `running`,
    `next_run`,
    `execute_interval`,
    `function`,
    `require_once`,
    `sort_order`
) VALUES (
    'Telehealth_License_Refresh',
    '8x8 Telehealth License Status Refresh',
    1,
    0,
    NOW(),
    1440,
    'start_TelehealthLicenseRefresh',
    '/interface/modules/custom_modules/oe-module-telehealth-jse/scripts/license_refresh_background.php',
    120
);
#EndIf
