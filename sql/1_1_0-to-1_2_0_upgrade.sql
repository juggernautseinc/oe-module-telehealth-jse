--
-- Upgrade oe-module-telehealth-jse 1.1.0 -> 1.2.0
-- Recording feature toggle + recording download/metadata storage.
--

#IfMissingColumn module_oe_telehealth_8x8_jitsi recording_enabled
ALTER TABLE `module_oe_telehealth_8x8_jitsi`
  ADD COLUMN `recording_enabled` tinyint(1) NOT NULL DEFAULT 0;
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
