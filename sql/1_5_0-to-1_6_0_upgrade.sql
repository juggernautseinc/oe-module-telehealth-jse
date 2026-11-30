-- Provider telehealth seats (admin-enabled authorized providers).
-- Billing quantity = count of enabled seats (synced to MHDC/Stripe, next invoice).

#IfNotTable module_oe_telehealth_providers
CREATE TABLE IF NOT EXISTS `module_oe_telehealth_providers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `enabled_at` datetime DEFAULT NULL,
  `enabled_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_id` (`user_id`),
  KEY `idx_enabled` (`enabled`)
) ENGINE=InnoDB COMMENT='Admin-enabled telehealth provider seats for per-provider billing';
#EndIf
