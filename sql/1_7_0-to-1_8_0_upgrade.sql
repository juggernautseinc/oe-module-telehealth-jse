-- Security hardening: room token expiry for patient join links (H3)
#IfMissingColumn module_oe_telehealth_patient_presence room_expires_at
ALTER TABLE `module_oe_telehealth_patient_presence`
  ADD COLUMN `room_expires_at` datetime DEFAULT NULL,
  ADD KEY `idx_room_expires_at` (`room_expires_at`);
#EndIf
