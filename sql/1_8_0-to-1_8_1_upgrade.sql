-- C3: encrypted per-install MHDC API key on clinic module
#IfMissingColumn module_oe_telehealth_8x8_jitsi mhdc_install_api_key
ALTER TABLE `module_oe_telehealth_8x8_jitsi` ADD `mhdc_install_api_key` TEXT NULL;
#EndIf
