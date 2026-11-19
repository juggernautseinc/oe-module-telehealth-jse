--
-- Upgrade oe-module-telehealth-jse 1.0.0 -> 1.1.0
-- Stores encrypted JaaS credentials and webhook secret in module settings table.
--

#IfNotTable module_oe_telehealth_8x8_jitsi
CREATE TABLE IF NOT EXISTS `module_oe_telehealth_8x8_jitsi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `webhook_secret` text DEFAULT NULL,
  `jaas_app_id` text DEFAULT NULL,
  `jaas_api_key` text DEFAULT NULL,
  `jaas_private_key` longtext DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB COMMENT='Module settings storage for 8x8 Jitsi telehealth';
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi webhook_secret
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
  ADD COLUMN `webhook_secret` text DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi jaas_app_id
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
  ADD COLUMN `jaas_app_id` text DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi jaas_api_key
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
  ADD COLUMN `jaas_api_key` text DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi jaas_private_key
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
  ADD COLUMN `jaas_private_key` longtext DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi created_at
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
  ADD COLUMN `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi updated_at
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
  ADD COLUMN `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
#EndIf
