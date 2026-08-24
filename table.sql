#IfNotTable module_oe_telehealth_patient_presence
CREATE TABLE IF NOT EXISTS `module_oe_telehealth_patient_presence` (
`id` int(11) NOT NULL AUTO_INCREMENT,
`room_id` varchar(128) NOT NULL,
`patient_name` varchar(255) NOT NULL,
`patient_pid` int(11) DEFAULT NULL,
`patient_phone` varchar(32) DEFAULT NULL,
`is_present` tinyint(1) NOT NULL DEFAULT 0,
`link_sent_by` int(11) DEFAULT NULL,
`link_sent_at` datetime DEFAULT NULL,
`created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
`last_updated` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
PRIMARY KEY (`id`),
UNIQUE KEY `uniq_room_id` (`room_id`),
KEY `idx_is_present` (`is_present`),
KEY `idx_patient_pid` (`patient_pid`),
KEY `idx_link_sent_at` (`link_sent_at`),
KEY `idx_last_updated` (`last_updated`)
) ENGINE=InnoDB COMMENT='Tracks telehealth patient waiting/presence status by room';
#EndIf

#IfMissingColumn module_oe_telehealth_patient_presence patient_pid
ALTER TABLE `module_oe_telehealth_patient_presence`
ADD COLUMN `patient_pid` int(11) DEFAULT NULL,
ADD KEY `idx_patient_pid` (`patient_pid`);
#EndIf

#IfMissingColumn module_oe_telehealth_patient_presence patient_phone
ALTER TABLE `module_oe_telehealth_patient_presence`
ADD COLUMN `patient_phone` varchar(32) DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_patient_presence link_sent_by
ALTER TABLE `module_oe_telehealth_patient_presence`
ADD COLUMN `link_sent_by` int(11) DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_patient_presence link_sent_at
ALTER TABLE `module_oe_telehealth_patient_presence`
ADD COLUMN `link_sent_at` datetime DEFAULT NULL,
ADD KEY `idx_link_sent_at` (`link_sent_at`);
#EndIf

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

#IfMissingColumn module_oe_telehealth_8x8_jitsi webhook_secret
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `webhook_secret` text DEFAULT NULL;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi created_at
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi updated_at
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
#EndIf

#IfMissingColumn module_oe_telehealth_8x8_jitsi recording_enabled
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `recording_enabled` tinyint(1) NOT NULL DEFAULT 0;
#EndIf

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

#IfNotTable module_oe_telehealth_recordings
CREATE TABLE IF NOT EXISTS `module_oe_telehealth_recordings` (
`id` int(11) NOT NULL AUTO_INCREMENT,
`idempotency_key` varchar(64) DEFAULT NULL,
`session_id` varchar(128) DEFAULT NULL,
`room_id` varchar(128) DEFAULT NULL,
`app_id` varchar(255) DEFAULT NULL,
`patient_pid` int(11) DEFAULT NULL,
`preauth_url` text DEFAULT NULL,
`local_path` text DEFAULT NULL,
`document_id` int(11) DEFAULT NULL,
`file_name` varchar(255) DEFAULT NULL,
`mime_type` varchar(128) DEFAULT NULL,
`file_size` bigint(20) DEFAULT NULL,
`status` varchar(32) NOT NULL DEFAULT 'pending',
`error_message` text DEFAULT NULL,
`recorded_at` datetime DEFAULT NULL,
`downloaded_at` datetime DEFAULT NULL,
`created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
`updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
PRIMARY KEY (`id`),
UNIQUE KEY `uniq_idempotency_key` (`idempotency_key`),
KEY `idx_room_id` (`room_id`),
KEY `idx_session_id` (`session_id`),
KEY `idx_patient_pid` (`patient_pid`),
KEY `idx_status` (`status`),
KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB COMMENT='Telehealth JaaS recording downloads and metadata';
#EndIf

