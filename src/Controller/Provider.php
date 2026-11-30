<?php

/**
 * Provider Controller for Telehealth
 *
 * @package OeTelehealth8x8Jitsi
 * @author OpenEMR
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Controller;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Logging\SystemLogger;

class Provider
{
    /** @var SystemLogger */
    private SystemLogger $logger;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->logger = new SystemLogger();
    }

    /**
     * Updates the patient's presence status in a telehealth room
     *
     * @param string $roomId The telehealth room identifier
     * @param string $patientName The patient's display name
     * @param bool $isPresent Whether the patient is present (true) or has left (false)
     * @return bool Success status
     */
    public function updatePatientPresence(string $roomId, string $patientName, bool $isPresent): bool
    {
        try {
            // First check if a record exists for this room
            $existingRecord = $this->getPatientPresenceStatus($roomId);

            // Webhooks and presence probes must not create orphan rooms (H5).
            // Room rows are created by invite/launch paths only.
            if (!$existingRecord) {
                $this->logger->debug('Ignoring presence update for unknown room', [
                    'room_prefix' => substr($roomId, 0, 8),
                ]);
                return false;
            }

            $sql = "UPDATE module_oe_telehealth_patient_presence SET
                    patient_name = ?,
                    is_present = ?,
                    last_updated = NOW()
                    WHERE room_id = ?";
            $params = [$patientName, $isPresent ? 1 : 0, $roomId];

            QueryUtils::sqlStatementThrowException($sql, $params);

            $this->logger->debug("Updated patient presence status", [
                'room_id' => $roomId,
                'patient' => $patientName,
                'status' => $isPresent ? 'present' : 'absent'
            ]);

            return true;

        } catch (\Exception $e) {
            $this->logger->error("Error updating patient presence", [
                'error' => $e->getMessage(),
                'room_id' => $roomId
            ]);

            return false;
        }
    }

    /**
     * Gets the patient's presence status for a specific room
     *
     * @param string $roomId The telehealth room identifier
     * @return array|null Patient presence data or null if not found
     */
    public function getPatientPresenceStatus(string $roomId): ?array
    {
        try {
            $sql = "SELECT id, room_id, patient_name, patient_pid, patient_phone, is_present,
                           link_sent_by, link_sent_at, created_at, last_updated
                    FROM module_oe_telehealth_patient_presence WHERE room_id = ?";
            $result = QueryUtils::fetchRecords($sql, [$roomId]);

            return $result[0] ?? null;

        } catch (\Exception $e) {
            $this->logger->error("Error fetching patient presence", [
                'error' => $e->getMessage(),
                'room_id' => $roomId
            ]);

            return null;
        }
    }

    /**
     * Gets presence status for all active telehealth rooms
     *
     * @param int $minutesThreshold Only return rooms with activity in the last X minutes (default 30)
     * @return array List of rooms with patient presence information
     */
    public function getAllActiveRoomsWithPresence(int $minutesThreshold = 30): array
    {
        try {
            $sql = "SELECT id, room_id, patient_name, patient_pid, patient_phone, is_present,
                           link_sent_by, link_sent_at, created_at, last_updated
                    FROM module_oe_telehealth_patient_presence
                   WHERE last_updated >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
                   ORDER BY last_updated DESC";

            return QueryUtils::fetchRecords($sql, [$minutesThreshold]);

        } catch (\Exception $e) {
            $this->logger->error("Error fetching active rooms", [
                'error' => $e->getMessage()
            ]);

            return [];
        }
    }

    /**
     * Cleans up old patient presence records
     *
     * @param int $hoursCutoff Remove records older than X hours (default 24)
     * @return int Number of records removed
     */
    public function cleanupOldRecords(int $hoursCutoff = 24): int
    {
        try {
            $sql = "DELETE FROM module_oe_telehealth_patient_presence
                   WHERE last_updated < DATE_SUB(NOW(), INTERVAL ? HOUR)";

            $result = QueryUtils::sqlStatementThrowException($sql, [$hoursCutoff]);
            $rowsAffected = $result->rowCount();

            $this->logger->debug("Cleaned up old patient presence records", [
                'removed_count' => $rowsAffected,
                'hours_cutoff' => $hoursCutoff
            ]);

            return $rowsAffected;

        } catch (\Exception $e) {
            $this->logger->error("Error cleaning up old records", [
                'error' => $e->getMessage()
            ]);

            return 0;
        }
    }
}
