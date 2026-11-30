<?php

/**
 * Gate provider telehealth session start: patient must be arrived and have an active encounter.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Service;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Logging\SystemLogger;
use Psr\Log\LoggerInterface;

class SessionStartGateService
{
    /**
     * Appointment status option_ids treated as arrived / in-clinic.
     * @var list<string>
     */
    private const ARRIVED_STATUSES = ['@', '~', '<'];

    private LoggerInterface $logger;

    public function __construct(?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new SystemLogger();
    }

    /**
     * @return array{
     *   ok: bool,
     *   arrived: bool,
     *   has_active_encounter: bool,
     *   appt_status: string|null,
     *   appt_status_title: string|null,
     *   encounter: int|null,
     *   pc_eid: int|null,
     *   warnings: list<string>,
     *   message: string
     * }
     */
    public function evaluate(int $pid, ?int $pcEid = null): array
    {
        $result = [
            'ok' => false,
            'arrived' => false,
            'has_active_encounter' => false,
            'appt_status' => null,
            'appt_status_title' => null,
            'encounter' => null,
            'pc_eid' => $pcEid,
            'warnings' => [],
            'message' => '',
        ];

        if ($pid <= 0) {
            $result['warnings'][] = xl('A patient is required to start a telehealth session.');
            $result['message'] = $result['warnings'][0];
            return $result;
        }

        $appt = $this->resolveAppointment($pid, $pcEid);
        $status = is_array($appt) ? trim((string) ($appt['pc_apptstatus'] ?? '')) : '';
        $result['appt_status'] = $status !== '' ? $status : null;
        $result['pc_eid'] = is_array($appt) && !empty($appt['pc_eid'])
            ? (int) $appt['pc_eid']
            : $pcEid;
        $result['appt_status_title'] = $this->statusTitle($status);

        $result['arrived'] = $this->isArrivedStatus($status);
        if (!$result['arrived']) {
            $label = $result['appt_status_title'] ?: ($status !== '' ? $status : xl('None'));
            $result['warnings'][] = xl('Patient is not marked as arrived on the Flow Board.')
                . ' ' . xl('Current status') . ': ' . $label . '.';
        }

        $encounterId = $this->resolveActiveEncounterId($pid, $result['pc_eid']);
        $result['encounter'] = $encounterId;
        $result['has_active_encounter'] = $encounterId !== null && $encounterId > 0;
        if (!$result['has_active_encounter']) {
            $result['warnings'][] = xl('There is no active encounter for this patient today.');
        }

        $result['ok'] = $result['arrived'] && $result['has_active_encounter'];
        if ($result['ok']) {
            $result['message'] = xl('Patient is arrived and has an active encounter. Telehealth session may start.');
        } else {
            $result['message'] = xl('Cannot start telehealth session yet.')
                . ' ' . implode(' ', $result['warnings']);
        }

        return $result;
    }

    public function isArrivedStatus(string $status): bool
    {
        $status = trim($status);
        if ($status === '') {
            return false;
        }
        if (in_array($status, self::ARRIVED_STATUSES, true)) {
            return true;
        }

        // Fallback: list title contains "arrived"
        $title = strtolower((string) $this->statusTitle($status));
        return str_contains($title, 'arrived') || str_contains($title, 'in exam');
    }

    private function statusTitle(string $status): ?string
    {
        if ($status === '') {
            return null;
        }
        try {
            $row = QueryUtils::querySingleRow(
                "SELECT title FROM list_options
                 WHERE list_id = 'apptstat' AND option_id = ? AND activity = 1
                 LIMIT 1",
                [$status]
            );
            if (is_array($row) && isset($row['title'])) {
                return (string) $row['title'];
            }
        } catch (\Throwable $e) {
            $this->logger->error('Unable to resolve appt status title', ['error' => $e->getMessage()]);
        }
        return null;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function resolveAppointment(int $pid, ?int $pcEid): ?array
    {
        try {
            if ($pcEid !== null && $pcEid > 0) {
                $row = QueryUtils::querySingleRow(
                    'SELECT pc_eid, pc_pid, pc_apptstatus, pc_eventDate, pc_startTime
                     FROM openemr_postcalendar_events
                     WHERE pc_eid = ? AND pc_pid = ?
                     LIMIT 1',
                    [$pcEid, $pid]
                );
                return is_array($row) ? $row : null;
            }

            // Prefer today's appointment (telehealth categories first if present).
            $row = QueryUtils::querySingleRow(
                "SELECT e.pc_eid, e.pc_pid, e.pc_apptstatus, e.pc_eventDate, e.pc_startTime
                 FROM openemr_postcalendar_events e
                 LEFT JOIN openemr_postcalendar_categories c ON c.pc_catid = e.pc_catid
                 WHERE e.pc_pid = ?
                   AND e.pc_eventDate = CURDATE()
                 ORDER BY
                   CASE
                     WHEN c.pc_constant_id IN ('telehealthnewpatient','telehealthestablished') THEN 0
                     WHEN c.pc_catname LIKE '%telehealth%' THEN 0
                     ELSE 1
                   END,
                   e.pc_startTime ASC
                 LIMIT 1",
                [$pid]
            );
            return is_array($row) ? $row : null;
        } catch (\Throwable $e) {
            $this->logger->error('Unable to resolve appointment for telehealth gate', [
                'pid' => $pid,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function resolveActiveEncounterId(int $pid, ?int $pcEid): ?int
    {
        try {
            // Tracker row often gains encounter when visit is opened.
            if ($pcEid !== null && $pcEid > 0) {
                $tracker = QueryUtils::querySingleRow(
                    'SELECT encounter FROM patient_tracker
                     WHERE pid = ? AND eid = ?
                     ORDER BY id DESC LIMIT 1',
                    [$pid, $pcEid]
                );
                if (is_array($tracker) && (int) ($tracker['encounter'] ?? 0) > 0) {
                    return (int) $tracker['encounter'];
                }
            }

            $enc = QueryUtils::querySingleRow(
                "SELECT encounter FROM form_encounter
                 WHERE pid = ?
                   AND DATE(`date`) = CURDATE()
                   AND (date_end IS NULL OR date_end = '0000-00-00 00:00:00' OR date_end >= NOW())
                 ORDER BY id DESC
                 LIMIT 1",
                [$pid]
            );
            if (is_array($enc) && (int) ($enc['encounter'] ?? 0) > 0) {
                return (int) $enc['encounter'];
            }
        } catch (\Throwable $e) {
            $this->logger->error('Unable to resolve active encounter for telehealth gate', [
                'pid' => $pid,
                'error' => $e->getMessage(),
            ]);
        }
        return null;
    }
}
