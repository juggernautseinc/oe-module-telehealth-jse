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
`room_expires_at` datetime DEFAULT NULL,
`created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
`last_updated` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
PRIMARY KEY (`id`),
UNIQUE KEY `uniq_room_id` (`room_id`),
KEY `idx_is_present` (`is_present`),
KEY `idx_patient_pid` (`patient_pid`),
KEY `idx_link_sent_at` (`link_sent_at`),
KEY `idx_room_expires_at` (`room_expires_at`),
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
`webhook_secret` text,
`mhdc_install_api_key` text DEFAULT NULL,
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

#IfMissingColumn module_oe_telehealth_8x8_jitsi mhdc_install_api_key
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `mhdc_install_api_key` text DEFAULT NULL;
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

#IfMissingColumn module_oe_telehealth_8x8_jitsi transcription_enabled
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
ADD COLUMN `transcription_enabled` tinyint(1) NOT NULL DEFAULT 0;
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

#IfNotTable module_oe_telehealth_transcripts
CREATE TABLE IF NOT EXISTS `module_oe_telehealth_transcripts` (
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
UNIQUE KEY `uniq_transcript_idempotency_key` (`idempotency_key`),
KEY `idx_transcript_room_id` (`room_id`),
KEY `idx_transcript_session_id` (`session_id`),
KEY `idx_transcript_patient_pid` (`patient_pid`),
KEY `idx_transcript_status` (`status`),
KEY `idx_transcript_created_at` (`created_at`)
) ENGINE=InnoDB COMMENT='Telehealth JaaS transcript downloads and metadata';
#EndIf

-- Calendar categories seeded on module install (patient appointment types).
-- Uses stable pc_constant_id values so re-install / upgrade is idempotent.
#IfNotRow openemr_postcalendar_categories pc_constant_id telehealthnewpatient
INSERT INTO `openemr_postcalendar_categories` (
    `pc_constant_id`, `pc_catname`, `pc_catcolor`, `pc_catdesc`,
    `pc_recurrtype`, `pc_enddate`, `pc_recurrspec`, `pc_recurrfreq`, `pc_duration`,
    `pc_end_date_flag`, `pc_end_date_type`, `pc_end_date_freq`, `pc_end_all_day`,
    `pc_dailylimit`, `pc_cattype`, `pc_active`, `pc_seq`, `aco_spec`
) VALUES (
    'telehealthnewpatient',
    'Telehealth New Patient',
    '#ffcc66',
    'Telehealth new patient',
    0,
    NULL,
    'a:5:{s:17:"event_repeat_freq";s:1:"0";s:22:"event_repeat_freq_type";s:1:"0";s:19:"event_repeat_on_num";s:1:"1";s:19:"event_repeat_on_day";s:1:"0";s:20:"event_repeat_on_freq";s:1:"0";}',
    0,
    1800,
    0,
    0,
    0,
    0,
    0,
    0,
    1,
    25,
    'encounters|notes'
);
#EndIf

-- Daily license refresh from MHDC (soft-block stays fail-closed if status goes stale).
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

#IfNotRow openemr_postcalendar_categories pc_constant_id telehealthestablished
INSERT INTO `openemr_postcalendar_categories` (
    `pc_constant_id`, `pc_catname`, `pc_catcolor`, `pc_catdesc`,
    `pc_recurrtype`, `pc_enddate`, `pc_recurrspec`, `pc_recurrfreq`, `pc_duration`,
    `pc_end_date_flag`, `pc_end_date_type`, `pc_end_date_freq`, `pc_end_all_day`,
    `pc_dailylimit`, `pc_cattype`, `pc_active`, `pc_seq`, `aco_spec`
) VALUES (
    'telehealthestablished',
    'Telehealth Established',
    '#ffff00',
    'Telehealth Established',
    0,
    NULL,
    'a:5:{s:17:"event_repeat_freq";s:1:"0";s:22:"event_repeat_freq_type";s:1:"0";s:19:"event_repeat_on_num";s:1:"1";s:19:"event_repeat_on_day";s:1:"0";s:20:"event_repeat_on_freq";s:1:"0";}',
    0,
    1800,
    0,
    0,
    0,
    0,
    0,
    0,
    1,
    26,
    'encounters|notes'
);
#EndIf


#IfMissingColumn module_oe_telehealth_patient_presence room_expires_at
ALTER TABLE `module_oe_telehealth_patient_presence`
ADD COLUMN `room_expires_at` datetime DEFAULT NULL,
ADD KEY `idx_room_expires_at` (`room_expires_at`);
#EndIf
