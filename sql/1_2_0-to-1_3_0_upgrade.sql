-- License / Stripe Checkout cache fields for MHDC-orchestrated paywall
#IfMissingColumn module_oe_telehealth_8x8_jitsi billing_email
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `billing_email` varchar(255) DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi clinic_name
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `clinic_name` varchar(255) DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi license_status
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `license_status` varchar(32) NOT NULL DEFAULT 'unconfigured';
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi license_checked_at
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `license_checked_at` datetime DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi trial_ends_at
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `trial_ends_at` datetime DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi license_expires_at
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `license_expires_at` datetime DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi install_uuid_snapshot
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `install_uuid_snapshot` varchar(64) DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi stripe_customer_id
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `stripe_customer_id` varchar(128) DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi checkout_session_id
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `checkout_session_id` varchar(128) DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi credential_mode
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `credential_mode` varchar(16) NOT NULL DEFAULT 'hosted';
#EndIf
