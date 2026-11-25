<?php

/**
 * Patient meeting invite helpers (email baseline via email_queue).
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Service;

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthPatientInviteException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModulePaths;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\PublicBaseUrl;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Core\OEGlobalsBag;

class PatientInviteService
{
    public const MODULE_PUBLIC = '/interface/modules/custom_modules/oe-module-telehealth-jse/public';
    public const SUBJECT = 'Join your telehealth visit';

    /**
     * Resolve local room for status/lookup without creating a new token.
     * Prefer stored token; else legacy md5 only when that room row exists.
     * Empty string means no meeting/invite room yet (Flow Board blue camera).
     */
    public function buildLocalRoomId(int $pid): string
    {
        return $this->resolveExistingRoomToken($pid) ?? '';
    }

    /**
     * Lookup-only room resolution (no INSERT). Used by status APIs.
     */
    public function resolveExistingRoomToken(int $pid): ?string
    {
        if ($pid <= 0) {
            return null;
        }

        $row = QueryUtils::querySingleRow(
            'SELECT room_id FROM module_oe_telehealth_patient_presence
             WHERE patient_pid = ?
             ORDER BY last_updated DESC, id DESC
             LIMIT 1',
            [$pid]
        );

        if (is_array($row) && !empty($row['room_id'])) {
            $existing = trim((string) $row['room_id']);
            if ($existing !== '' && $this->isValidRoomTokenFormat($existing)) {
                return $existing;
            }
        }

        $legacy = $this->legacyDeterministicRoomId($pid);
        $legacyRow = QueryUtils::querySingleRow(
            'SELECT room_id FROM module_oe_telehealth_patient_presence WHERE room_id = ? LIMIT 1',
            [$legacy]
        );
        if (is_array($legacyRow) && !empty($legacyRow['room_id'])) {
            return $legacy;
        }

        return null;
    }

    /**
     * Cryptographically random room token stored on presence row (H1/L2).
     * Reuses an existing active token for the pid when present.
     * Call only from meeting launch / invite queue paths.
     */
    public function getOrCreateRoomToken(int $pid): string
    {
        if ($pid <= 0) {
            throw new TelehealthPatientInviteException(
                xl('No patient is selected. Open a patient chart before starting telehealth.')
            );
        }

        $existing = $this->resolveExistingRoomToken($pid);
        if ($existing !== null && $existing !== '') {
            return $existing;
        }

        $token = bin2hex(random_bytes(16));
        $this->ensurePresenceRoomRow($pid, $token, null);

        return $token;
    }

    /**
     * @deprecated Guessable; retained only for reading historical rows/links.
     */
    public function legacyDeterministicRoomId(int $pid): string
    {
        return md5((string) $pid . 'telehealth_room');
    }

    public function isValidRoomTokenFormat(string $room): bool
    {
        $room = trim($room);
        // New tokens: 32 hex chars. Legacy md5 rooms: also 32 hex. Reject anything else.
        return $room !== '' && (bool) preg_match('/^[a-f0-9]{32}$/i', $room);
    }

    /**
     * True when room_id is registered for an invite/meeting (required for patient join).
     */
    public function isKnownRoomToken(string $room): bool
    {
        $room = trim($room);
        if (!$this->isValidRoomTokenFormat($room)) {
            return false;
        }

        try {
            $row = QueryUtils::querySingleRow(
                'SELECT id FROM module_oe_telehealth_patient_presence WHERE room_id = ? LIMIT 1',
                [$room]
            );
        } catch (\Throwable $e) {
            return false;
        }

        return is_array($row) && !empty($row['id']);
    }

    /**
     * True when room_expires_at is set and in the past (H3).
     */
    public function isRoomExpired(string $room): bool
    {
        $room = trim($room);
        if ($room === '') {
            return true;
        }
        try {
            $row = QueryUtils::querySingleRow(
                'SELECT room_expires_at FROM module_oe_telehealth_patient_presence WHERE room_id = ? LIMIT 1',
                [$room]
            );
        } catch (\Throwable $e) {
            // Column may not exist pre-upgrade; treat as not expired.
            return false;
        }
        if (!is_array($row)) {
            return true;
        }
        $expires = trim((string) ($row['room_expires_at'] ?? ''));
        if ($expires === '') {
            return false;
        }
        $ts = strtotime($expires);
        return $ts !== false && $ts < time();
    }

    /**
     * @param array{fname?:string,lname?:string}|null $patient
     */
    private function ensurePresenceRoomRow(int $pid, string $roomId, ?array $patient): void
    {
        $existing = QueryUtils::querySingleRow(
            'SELECT id FROM module_oe_telehealth_patient_presence WHERE room_id = ? LIMIT 1',
            [$roomId]
        );
        if (is_array($existing) && !empty($existing['id'])) {
            QueryUtils::sqlStatementThrowException(
                'UPDATE module_oe_telehealth_patient_presence
                 SET patient_pid = COALESCE(patient_pid, ?), last_updated = NOW()
                 WHERE room_id = ?',
                [$pid, $roomId]
            );
            return;
        }

        $name = '';
        if (is_array($patient)) {
            $name = trim(($patient['fname'] ?? '') . ' ' . ($patient['lname'] ?? ''));
        }
        if ($name === '') {
            $name = 'pid ' . $pid;
        }

        try {
            QueryUtils::sqlStatementThrowException(
                'INSERT INTO module_oe_telehealth_patient_presence
                    (room_id, patient_name, patient_pid, is_present, room_expires_at, created_at, last_updated)
                 VALUES (?, ?, ?, 0, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW(), NOW())',
                [$roomId, $name, $pid]
            );
        } catch (\Throwable $e) {
            // Pre-1.8.0 schema without room_expires_at
            QueryUtils::sqlStatementThrowException(
                'INSERT INTO module_oe_telehealth_patient_presence
                    (room_id, patient_name, patient_pid, is_present, created_at, last_updated)
                 VALUES (?, ?, ?, 0, NOW(), NOW())',
                [$roomId, $name, $pid]
            );
        }
    }

    /**
     * Prefer trusted Direct email (email_direct), fall back to standard email.
     *
     * @return array{
     *   pid: int,
     *   fname: string,
     *   lname: string,
     *   email: string,
     *   email_direct: string,
     *   invite_email: string
     * }
     */
    public function getPatientContact(int $pid): array
    {
        if ($pid <= 0) {
            throw new TelehealthPatientInviteException(
                xl('No patient is selected. Open a patient chart before starting telehealth.')
            );
        }

        $row = QueryUtils::querySingleRow(
            'SELECT pid, fname, lname, email, email_direct
             FROM patient_data
             WHERE pid = ?
             LIMIT 1',
            [$pid]
        );

        if (!is_array($row) || empty($row['pid'])) {
            throw new TelehealthPatientInviteException(
                xl('Patient chart was not found. Verify the patient ID and try again.')
            );
        }

        $direct = trim((string) ($row['email_direct'] ?? ''));
        $email = trim((string) ($row['email'] ?? ''));
        $inviteEmail = $direct !== '' ? $direct : $email;

        return [
            'pid' => (int) $row['pid'],
            'fname' => (string) ($row['fname'] ?? ''),
            'lname' => (string) ($row['lname'] ?? ''),
            'email' => $email,
            'email_direct' => $direct,
            'invite_email' => $inviteEmail,
        ];
    }

    /**
     * @return array{
     *   pid: int,
     *   fname: string,
     *   lname: string,
     *   email: string,
     *   email_direct: string,
     *   invite_email: string
     * }
     */
    public function requireInviteEmail(int $pid): array
    {
        $patient = $this->getPatientContact($pid);
        $inviteEmail = $patient['invite_email'];

        if ($inviteEmail === '' || !filter_var($inviteEmail, FILTER_VALIDATE_EMAIL)) {
            throw new TelehealthPatientInviteException(
                xl('This patient does not have a trusted email address on file. Add a Direct/trusted email (or standard email) in the patient chart before starting telehealth.')
            );
        }

        $patient['invite_email'] = $inviteEmail;
        return $patient;
    }

    public function buildPatientJoinUrl(string $room): string
    {
        $room = trim($room);
        if ($room === '') {
            throw new TelehealthPatientInviteException(xl('Meeting room is missing.'));
        }

        $base = PublicBaseUrl::resolve();
        if ($base === '') {
            throw new TelehealthPatientInviteException(xl('Unable to build meeting link: missing host.'));
        }

        // Build /interface/modules/.../public path. Only prefix webroot when the
        // current request is actually under that webroot (some Docker layouts set
        // webroot=/openemr while the browser hits http://localhost:8300/interface/...).
        $webroot = rtrim((string) (OEGlobalsBag::getInstance()->get('webroot') ?? ''), '/');
        $relative = '/interface/modules/custom_modules/' . ModulePaths::moduleDirectoryName() . '/public';
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $publicPath = $relative;
        if ($webroot !== '' && $webroot !== '/' && $scriptName !== '' && str_starts_with($scriptName, $webroot . '/')) {
            $publicPath = $webroot . $relative;
        }

        return rtrim($base, '/') . $publicPath . '/patient.php?q=' . rawurlencode($room);
    }

    /**
     * Opaque marker embedded in queued body (no pid) so we can find invites (L1).
     */
    public function inviteMarker(int $pid, string $localRoomId): string
    {
        $token = hash('sha256', 'telehealth-invite|' . $pid . '|' . $localRoomId);
        return '[telehealth-invite t=' . $token . ']';
    }

    /**
     * Legacy marker with pid (historical email_queue rows).
     */
    public function legacyInviteMarker(int $pid, string $localRoomId): string
    {
        return '[telehealth-invite pid=' . $pid . ' room=' . $localRoomId . ']';
    }

    /**
     * Latest telehealth invite queue row for this patient + meeting room.
     *
     * @return array{
     *   invited: bool,
     *   queued: bool,
     *   sent: bool,
     *   error: bool,
     *   datetime_queued: string|null,
     *   datetime_sent: string|null,
     *   recipient: string|null,
     *   queue_id: int|null,
     *   error_message: string|null
     * }
     */
    public function getInviteStatus(int $pid, ?string $localRoomId = null): array
    {
        if ($localRoomId === null || $localRoomId === '') {
            $localRoomId = $this->resolveExistingRoomToken($pid) ?? '';
        }
        if ($localRoomId === '') {
            return [
                'invited' => false,
                'queued' => false,
                'sent' => false,
                'error' => false,
                'datetime_queued' => null,
                'datetime_sent' => null,
                'recipient' => null,
                'queue_id' => null,
                'error_message' => null,
            ];
        }

        $marker = $this->inviteMarker($pid, $localRoomId);
        $legacyMarker = $this->legacyInviteMarker($pid, $localRoomId);

        $row = QueryUtils::querySingleRow(
            'SELECT id, recipient, sent, error, error_message, datetime_queued, datetime_sent, body
             FROM email_queue
             WHERE body LIKE ? OR body LIKE ?
             ORDER BY id DESC
             LIMIT 1',
            ['%' . $marker . '%', '%' . $legacyMarker . '%']
        );

        if (!is_array($row) || empty($row['id'])) {
            return [
                'invited' => false,
                'queued' => false,
                'sent' => false,
                'error' => false,
                'datetime_queued' => null,
                'datetime_sent' => null,
                'recipient' => null,
                'queue_id' => null,
                'error_message' => null,
            ];
        }

        $sent = (int) ($row['sent'] ?? 0) === 1;
        $error = (int) ($row['error'] ?? 0) === 1;

        return [
            'invited' => true,
            'queued' => !$sent,
            'sent' => $sent,
            'error' => $error,
            'datetime_queued' => $row['datetime_queued'] ?? null,
            'datetime_sent' => $row['datetime_sent'] ?? null,
            'recipient' => $row['recipient'] ?? null,
            'queue_id' => (int) $row['id'],
            'error_message' => $row['error_message'] ?? null,
        ];
    }

    public function hasInviteForMeeting(int $pid, ?string $localRoomId = null): bool
    {
        return $this->getInviteStatus($pid, $localRoomId)['invited'] === true;
    }

    /**
     * Queue invite only if none exists yet for this patient+meeting.
     *
     * @return array{queued_now: bool, status: array<string,mixed>, join_url: string}
     */
    public function queueInviteIfNeeded(int $pid, ?string $resolvedRoomForLink = null): array
    {
        $patient = $this->requireInviteEmail($pid);
        $localRoom = $this->getOrCreateRoomToken($pid);
        $status = $this->getInviteStatus($pid, $localRoom);
        // Link should use the room the patient will open (resolved/namespaced when known).
        $linkRoom = $resolvedRoomForLink !== null && trim($resolvedRoomForLink) !== ''
            ? trim($resolvedRoomForLink)
            : $localRoom;
        $joinUrl = $this->buildPatientJoinUrl($linkRoom);

        if ($status['invited']) {
            return [
                'queued_now' => false,
                'status' => $status,
                'join_url' => $joinUrl,
            ];
        }

        $this->queueMeetingInviteEmail($patient, $joinUrl, $localRoom);
        // Best-effort: flush email_queue immediately so Flow Board can go green without waiting.
        $this->tryFlushEmailQueue();
        $status = $this->getInviteStatus($pid, $localRoom);

        return [
            'queued_now' => true,
            'status' => $status,
            'join_url' => $joinUrl,
            'recipient' => $patient['invite_email'],
        ];
    }

    /**
     * @param array{pid:int,fname:string,lname:string,invite_email:string} $patient
     */
    public function queueMeetingInviteEmail(array $patient, string $joinUrl, ?string $localRoomId = null): void
    {
        $to = trim((string) ($patient['invite_email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new TelehealthPatientInviteException(
                xl('This patient does not have a trusted email address on file. Add a Direct/trusted email (or standard email) in the patient chart before starting telehealth.')
            );
        }

        $pid = (int) ($patient['pid'] ?? 0);
        if ($localRoomId === null || $localRoomId === '') {
            $localRoomId = $pid > 0 ? $this->getOrCreateRoomToken($pid) : '';
        }
        if ($pid <= 0 || $localRoomId === '') {
            throw new TelehealthPatientInviteException(xl('Unable to queue invite: missing patient or room.'));
        }

        $this->ensureMyMailerLoaded();

        if (!class_exists('\\MyMailer')) {
            throw new TelehealthPatientInviteException(
                xl('Email service is unavailable. Configure OpenEMR SMTP before sending telehealth invites.')
            );
        }

        if (!\MyMailer::isConfigured()) {
            throw new TelehealthPatientInviteException(
                xl('OpenEMR SMTP is not configured. Configure SMTP under Administration before emailing telehealth invites.')
            );
        }

        $sender = $this->resolveSenderEmail();
        if ($sender === '') {
            throw new TelehealthPatientInviteException(
                xl('No practice sender email is configured. Set the practice return email / patient reminder sender before queueing invites.')
            );
        }

        $subject = xl(self::SUBJECT);
        $marker = $this->inviteMarker($pid, $localRoomId);
        $body = xl('Please join your telehealth visit using this secure link:') . "\n\n"
            . $joinUrl . "\n\n"
            . xl('If the link does not open, copy and paste it into your browser.') . "\n\n"
            . $marker . "\n";

        $queued = \MyMailer::emailServiceQueue($sender, $to, $subject, $body);
        if ($queued !== true) {
            throw new TelehealthPatientInviteException(
                xl('Failed to place the telehealth invite into the email queue.')
            );
        }

        // Best-effort audit on presence table for Flow Board tooling.
        try {
            $authUserId = 0;
            if (class_exists('\\OpenEMR\\Common\\Session\\SessionWrapperFactory')) {
                $session = \OpenEMR\Common\Session\SessionWrapperFactory::getInstance()->getActiveSession();
                $authUserId = (int) ($session->get('authUserID') ?? 0);
            }
            $existing = QueryUtils::querySingleRow(
                'SELECT id FROM module_oe_telehealth_patient_presence WHERE room_id = ? LIMIT 1',
                [$localRoomId]
            );
            if (is_array($existing) && !empty($existing['id'])) {
                QueryUtils::sqlStatementThrowException(
                    'UPDATE module_oe_telehealth_patient_presence
                     SET patient_pid = ?, link_sent_by = ?, link_sent_at = NOW(), last_updated = NOW()
                     WHERE room_id = ?',
                    [$pid, $authUserId > 0 ? $authUserId : null, $localRoomId]
                );
            } else {
                $name = trim(($patient['fname'] ?? '') . ' ' . ($patient['lname'] ?? ''));
                QueryUtils::sqlStatementThrowException(
                    'INSERT INTO module_oe_telehealth_patient_presence
                        (room_id, patient_name, patient_pid, is_present, link_sent_by, link_sent_at, created_at, last_updated)
                     VALUES (?, ?, ?, 0, ?, NOW(), NOW(), NOW())',
                    [$localRoomId, $name !== '' ? $name : ('pid ' . $pid), $pid, $authUserId > 0 ? $authUserId : null]
                );
            }
        } catch (\Throwable $e) {
            error_log('Telehealth invite presence audit failed: ' . $e->getMessage());
        }
    }

    private function ensureMyMailerLoaded(): void
    {
        if (class_exists('\\MyMailer', false)) {
            return;
        }

        $fileroot = (string) (OEGlobalsBag::getInstance()->get('fileroot') ?? '');
        $postmaster = $fileroot . '/library/classes/postmaster.php';
        if ($fileroot !== '' && is_readable($postmaster)) {
            require_once $postmaster;
        }
    }

    /**
     * Attempt to send pending email_queue rows now (Email_Service may be idle).
     */
    private function tryFlushEmailQueue(): void
    {
        try {
            $fileroot = (string) (OEGlobalsBag::getInstance()->get('fileroot') ?? '');
            $runner = $fileroot . '/library/email_service_run.php';
            if ($fileroot !== '' && is_readable($runner)) {
                require_once $runner;
            }
            if (function_exists('emailServiceRun')) {
                emailServiceRun();
            }
        } catch (\Throwable $e) {
            error_log('Telehealth invite email flush failed: ' . $e->getMessage());
        }
    }

    private function resolveSenderEmail(): string
    {
        $globals = OEGlobalsBag::getInstance();
        $candidates = [
            (string) ($globals->get('practice_return_email_path') ?? ''),
            (string) ($globals->get('patient_reminder_sender_email') ?? ''),
            (string) ($globals->get('SMTP_USER') ?? ''),
            (string) ($GLOBALS['practice_return_email_path'] ?? ''),
            (string) ($GLOBALS['patient_reminder_sender_email'] ?? ''),
        ];

        foreach ($candidates as $candidate) {
            $candidate = trim($candidate);
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                return $candidate;
            }
        }

        return '';
    }
}
