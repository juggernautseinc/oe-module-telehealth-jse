<?php

/**
 * Handles JaaS recording webhook processing and local downloads.
 *
 * @package OeTelehealth8x8Jitsi
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Service;

use Document;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthRecordingException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\SafeOutboundDownloader;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Security\StoragePathGuard;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Core\OEGlobalsBag;

class RecordingService
{
    private const MAX_DOWNLOAD_BYTES = 2147483648; // 2 GiB

    private SystemLogger $logger;
    private ModuleSettings $settings;
    private SafeOutboundDownloader $downloader;

    public function __construct(?ModuleSettings $settings = null, ?SafeOutboundDownloader $downloader = null, ?SystemLogger $logger = null)
    {
        $this->settings = $settings ?? new ModuleSettings();
        $this->downloader = $downloader ?? new SafeOutboundDownloader();
        $this->logger = $logger ?? new SystemLogger();
    }

    /**
     * Process a RECORDING_UPLOADED webhook payload.
     *
     * @param array<string,mixed> $event
     * @return array<string,mixed>
     */
    public function handleRecordingUploaded(array $event): array
    {
        if (!$this->settings->isRecordingEnabled()) {
            throw new TelehealthRecordingException('Recording feature is disabled in module settings.');
        }

        $idempotencyKey = trim((string) ($event['idempotencyKey'] ?? ''));
        $sessionId = trim((string) ($event['sessionId'] ?? ''));
        $fqn = trim((string) ($event['fqn'] ?? ''));
        $appId = trim((string) ($event['appId'] ?? ''));
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];

        $preauthUrl = $this->extractPreauthUrl($data);
        if ($preauthUrl === '') {
            throw new TelehealthRecordingException('RECORDING_UPLOADED payload missing download URL.');
        }

        $roomId = $this->extractRoomId($fqn, $appId);
        $patientPid = $this->resolvePatientPid($roomId);

        if ($idempotencyKey !== '') {
            $existing = QueryUtils::querySingleRow(
                'SELECT * FROM module_oe_telehealth_recordings WHERE idempotency_key = ? LIMIT 1',
                [$idempotencyKey]
            );
            if (is_array($existing) && ($existing['status'] ?? '') === 'downloaded') {
                return $existing;
            }
        }

        $recordId = $this->upsertPendingRecord([
            'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
            'session_id' => $sessionId !== '' ? $sessionId : null,
            'room_id' => $roomId !== '' ? $roomId : null,
            'app_id' => $appId !== '' ? $appId : null,
            'patient_pid' => $patientPid,
            'preauth_url' => $preauthUrl,
            'recorded_at' => $this->timestampToDatetime($event['timestamp'] ?? null),
        ]);

        try {
            $downloaded = $this->downloadRecordingFile($preauthUrl, $roomId !== '' ? $roomId : $sessionId);
            $documentId = null;
            if ($patientPid !== null && $patientPid > 0) {
                $documentId = $this->storePatientDocument(
                    $patientPid,
                    $downloaded['file_name'],
                    $downloaded['mime_type'],
                    $downloaded['bytes']
                );
            }

            $this->markDownloaded($recordId, $downloaded, $documentId);
            $row = QueryUtils::querySingleRow(
                'SELECT * FROM module_oe_telehealth_recordings WHERE id = ?',
                [$recordId]
            );
            return is_array($row) ? $row : ['id' => $recordId, 'status' => 'downloaded'];
        } catch (\Throwable $e) {
            $this->markFailed($recordId, $e->getMessage());
            $this->logger->error('Telehealth recording download failed', [
                'record_id' => $recordId,
                'error' => $e->getMessage(),
            ]);
            throw new TelehealthRecordingException($e->getMessage(), 0, $e);
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listRecordings(int $limit = 100, ?int $patientPid = null): array
    {
        $limit = max(1, min(500, $limit));
        try {
            if ($patientPid !== null && $patientPid > 0) {
                return QueryUtils::fetchRecords(
                    'SELECT * FROM module_oe_telehealth_recordings
                     WHERE patient_pid = ?
                     ORDER BY COALESCE(downloaded_at, created_at) DESC
                     LIMIT ' . (int) $limit,
                    [$patientPid]
                ) ?: [];
            }

            return QueryUtils::fetchRecords(
                'SELECT * FROM module_oe_telehealth_recordings
                 ORDER BY COALESCE(downloaded_at, created_at) DESC
                 LIMIT ' . (int) $limit
            ) ?: [];
        } catch (\Throwable $e) {
            $this->logger->error('Unable to list telehealth recordings (schema missing?)', [
                'error' => $e->getMessage(),
            ]);
            return [];
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getRecording(int $id): ?array
    {
        $row = QueryUtils::querySingleRow(
            'SELECT * FROM module_oe_telehealth_recordings WHERE id = ?',
            [$id]
        );
        return is_array($row) ? $row : null;
    }

    public function resolveLocalPath(array $recording): ?string
    {
        $path = trim((string) ($recording['local_path'] ?? ''));
        $fileName = trim((string) ($recording['file_name'] ?? ''));
        $candidate = $path !== '' ? $path : $fileName;
        if ($candidate === '') {
            return null;
        }
        return StoragePathGuard::resolveContainedPath($this->getRecordingStorageDir(), $candidate);
    }

    public function getStorageDirectory(): string
    {
        return $this->getRecordingStorageDir();
    }

    /**
     * @param array<string,mixed> $data
     */
    private function extractPreauthUrl(array $data): string
    {
        $candidates = [
            $data['preAuthenticatedLink'] ?? null,
            $data['preauthenticatedLink'] ?? null,
            $data['downloadLink'] ?? null,
            $data['link'] ?? null,
            $data['url'] ?? null,
        ];
        foreach ($candidates as $candidate) {
            $url = trim((string) $candidate);
            if ($url !== '' && preg_match('#^https?://#i', $url)) {
                return $url;
            }
        }
        return '';
    }

    private function extractRoomId(string $fqn, string $appId): string
    {
        if ($fqn === '') {
            return '';
        }
        if (str_contains($fqn, '/')) {
            $parts = explode('/', $fqn);
            return (string) end($parts);
        }
        if ($appId !== '' && str_starts_with($fqn, $appId)) {
            return trim(substr($fqn, strlen($appId)), '/');
        }
        return $fqn;
    }

    private function resolvePatientPid(string $roomId): ?int
    {
        if ($roomId === '') {
            return null;
        }
        try {
            $row = QueryUtils::querySingleRow(
                'SELECT patient_pid FROM module_oe_telehealth_patient_presence WHERE room_id = ? LIMIT 1',
                [$roomId]
            );
            if (is_array($row) && !empty($row['patient_pid'])) {
                return (int) $row['patient_pid'];
            }
        } catch (\Throwable $e) {
            $this->logger->error('Unable to resolve patient pid for recording room', [
                'room_id' => $roomId,
                'error' => $e->getMessage(),
            ]);
        }
        return null;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function upsertPendingRecord(array $data): int
    {
        $idempotencyKey = $data['idempotency_key'] ?? null;
        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $existing = QueryUtils::querySingleRow(
                'SELECT id FROM module_oe_telehealth_recordings WHERE idempotency_key = ? LIMIT 1',
                [$idempotencyKey]
            );
            if (is_array($existing) && !empty($existing['id'])) {
                $id = (int) $existing['id'];
                QueryUtils::sqlStatementThrowException(
                    'UPDATE module_oe_telehealth_recordings
                     SET session_id = ?, room_id = ?, app_id = ?, patient_pid = ?, preauth_url = ?,
                         recorded_at = ?, status = ?, error_message = NULL
                     WHERE id = ?',
                    [
                        $data['session_id'],
                        $data['room_id'],
                        $data['app_id'],
                        $data['patient_pid'],
                        $data['preauth_url'],
                        $data['recorded_at'],
                        'pending',
                        $id,
                    ]
                );
                return $id;
            }
        }

        QueryUtils::sqlStatementThrowException(
            'INSERT INTO module_oe_telehealth_recordings
                (idempotency_key, session_id, room_id, app_id, patient_pid, preauth_url, status, recorded_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['idempotency_key'],
                $data['session_id'],
                $data['room_id'],
                $data['app_id'],
                $data['patient_pid'],
                $data['preauth_url'],
                'pending',
                $data['recorded_at'],
            ]
        );

        $row = QueryUtils::querySingleRow('SELECT LAST_INSERT_ID() AS id');
        return (int) ($row['id'] ?? 0);
    }

    /**
     * @return array{bytes:string,file_name:string,mime_type:string,file_size:int,local_path:string}
     */
    private function downloadRecordingFile(string $url, string $nameHint): array
    {
        $downloaded = $this->downloader->download($url, self::MAX_DOWNLOAD_BYTES);
        $bytes = $downloaded['bytes'];
        $contentType = $downloaded['content_type'];
        $mime = $contentType !== '' ? strtok($contentType, ';') : 'video/mp4';
        $mime = $mime ?: 'video/mp4';

        $ext = match (true) {
            str_contains($mime, 'webm') => 'webm',
            str_contains($mime, 'mp4') => 'mp4',
            str_contains($mime, 'mpeg') => 'mpg',
            default => 'mp4',
        };

        $safeHint = preg_replace('/[^A-Za-z0-9_\-]/', '_', $nameHint) ?: 'recording';
        $fileName = 'telehealth_' . $safeHint . '_' . date('Ymd_His') . '.' . $ext;

        $dir = $this->getRecordingStorageDir();
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new TelehealthRecordingException('Unable to create recording storage directory.');
        }

        $localPath = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $fileName;
        if (file_put_contents($localPath, $bytes) === false) {
            throw new TelehealthRecordingException('Unable to write recording file to disk.');
        }

        return [
            'bytes' => $bytes,
            'file_name' => $fileName,
            'mime_type' => $mime,
            'file_size' => strlen($bytes),
            'local_path' => $localPath,
        ];
    }

    private function storePatientDocument(int $pid, string $fileName, string $mime, string $bytes): ?int
    {
        try {
            $categoryId = $this->resolveDocumentCategoryId();
            $doc = new Document();
            $error = $doc->createDocument($pid, $categoryId, $fileName, $mime, $bytes);
            if (!empty($error)) {
                $this->logger->error('Failed storing telehealth recording as patient document', [
                    'pid' => $pid,
                    'error' => $error,
                ]);
                return null;
            }
            $id = method_exists($doc, 'get_id') ? (int) $doc->get_id() : 0;
            return $id > 0 ? $id : null;
        } catch (\Throwable $e) {
            $this->logger->error('Exception storing telehealth recording document', [
                'pid' => $pid,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function resolveDocumentCategoryId(): int
    {
        try {
            $row = QueryUtils::querySingleRow(
                "SELECT id FROM categories WHERE name IN ('Telehealth Recordings', 'Medical Record', 'Patient Information') ORDER BY FIELD(name, 'Telehealth Recordings', 'Medical Record', 'Patient Information') LIMIT 1"
            );
            if (is_array($row) && !empty($row['id'])) {
                return (int) $row['id'];
            }
        } catch (\Throwable $e) {
            $this->logger->error('Unable to resolve document category for telehealth recording', [
                'error' => $e->getMessage(),
            ]);
        }
        return 3; // Medical Record fallback commonly present in OpenEMR
    }

    /**
     * @param array{local_path:string,file_name:string,mime_type:string,file_size:int} $downloaded
     */
    private function markDownloaded(int $recordId, array $downloaded, ?int $documentId): void
    {
        QueryUtils::sqlStatementThrowException(
            'UPDATE module_oe_telehealth_recordings
             SET local_path = ?, document_id = ?, file_name = ?, mime_type = ?, file_size = ?,
                 status = ?, downloaded_at = NOW(), error_message = NULL
             WHERE id = ?',
            [
                $downloaded['local_path'],
                $documentId,
                $downloaded['file_name'],
                $downloaded['mime_type'],
                $downloaded['file_size'],
                'downloaded',
                $recordId,
            ]
        );
    }

    private function markFailed(int $recordId, string $message): void
    {
        QueryUtils::sqlStatementThrowException(
            'UPDATE module_oe_telehealth_recordings
             SET status = ?, error_message = ?
             WHERE id = ?',
            ['failed', mb_substr($message, 0, 1000), $recordId]
        );
    }

    private function getRecordingStorageDir(): string
    {
        $globals = OEGlobalsBag::getInstance();
        $siteDir = (string) ($globals->get('OE_SITE_DIR') ?? '');
        if ($siteDir === '') {
            $siteDir = dirname(__DIR__, 6) . '/sites/default';
        }
        return rtrim($siteDir, DIRECTORY_SEPARATOR) . '/documents/telehealth_recordings';
    }

    private function timestampToDatetime(mixed $timestamp): ?string
    {
        if ($timestamp === null || $timestamp === '') {
            return null;
        }
        $ts = (int) $timestamp;
        // JaaS timestamps are milliseconds.
        if ($ts > 20000000000) {
            $ts = (int) floor($ts / 1000);
        }
        if ($ts <= 0) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }
}
