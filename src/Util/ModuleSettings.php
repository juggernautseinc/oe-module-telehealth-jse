<?php

/**
 * Module Settings Utility Class
 *
 * @package OeTelehealth8x8Jitsi
 * @author OpenEMR
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Util;

use OpenEMR\BC\ServiceContainer;
use OpenEMR\Common\Crypto\CryptoInterface;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Logging\SystemLogger;
use Psr\Log\LoggerInterface;

class ModuleSettings
{
    private LoggerInterface $logger;
    private CryptoInterface $crypto;

    public function __construct(?CryptoInterface $crypto = null, ?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new SystemLogger();
        $this->crypto = $crypto ?? ServiceContainer::getCrypto();
    }

    public function getJaasApiKey(): string
    {
        $envValue = trim((string) getenv('OE_TELEHEALTH_JAAS_API_KEY'));
        if ($envValue !== '') {
            return $envValue;
        }

        return $this->decryptSettingValue('jaas_api_key');
    }

    public function getJaasAppId(): string
    {
        $envValue = trim((string) getenv('OE_TELEHEALTH_JAAS_APP_ID'));
        if ($envValue !== '') {
            return $envValue;
        }

        return $this->decryptSettingValue('jaas_app_id');
    }

    public function getJaasPrivateKey(): string
    {
        $databaseValue = $this->decryptSettingValue('jaas_private_key');
        if ($databaseValue !== '') {
            return $databaseValue;
        }

        $envValue = trim((string) getenv('OE_TELEHEALTH_JAAS_PRIVATE_KEY'));
        if ($envValue !== '') {
            return $envValue;
        }

        return '';
    }

    public function hasEnvironmentOverrides(): bool
    {
        return trim((string) getenv('OE_TELEHEALTH_JAAS_API_KEY')) !== ''
            || trim((string) getenv('OE_TELEHEALTH_JAAS_APP_ID')) !== ''
            || trim((string) getenv('OE_TELEHEALTH_JAAS_PRIVATE_KEY')) !== '';
    }

    /**
     * Save encrypted JaaS credentials to module settings table.
     * If a value is null, the currently persisted DB value is preserved.
     */
    public function saveJaasCredentials(?string $appId, ?string $apiKey, ?string $privateKey = null, ?string $webhookSecret = null): bool
    {
        try {
            $current = $this->getRawSettingsRow();
            $rowId = isset($current['id']) ? (int) $current['id'] : 0;

            $appIdToPersist = $current['jaas_app_id'] ?? null;
            $apiKeyToPersist = $current['jaas_api_key'] ?? null;
            $privateKeyToPersist = $current['jaas_private_key'] ?? null;
            $webhookSecretToPersist = $current['webhook_secret'] ?? null;

            if ($appId !== null) {
                $trimmedAppId = trim($appId);
                if ($trimmedAppId === '') {
                    return false;
                }
                $appIdToPersist = $this->crypto->encryptForDatabase($trimmedAppId);
            }

            if ($apiKey !== null) {
                $trimmedApiKey = trim($apiKey);
                if ($trimmedApiKey === '') {
                    return false;
                }
                $apiKeyToPersist = $this->crypto->encryptForDatabase($trimmedApiKey);
            }

            if ($privateKey !== null) {
                $trimmedPrivateKey = trim($privateKey);
                if ($trimmedPrivateKey === '') {
                    return false;
                }
                $privateKeyToPersist = $this->crypto->encryptForDatabase($trimmedPrivateKey);
            }

            if ($webhookSecret !== null) {
                $trimmedWebhookSecret = trim($webhookSecret);
                if ($trimmedWebhookSecret === '') {
                    return false;
                }
                $webhookSecretToPersist = $this->crypto->encryptForDatabase($trimmedWebhookSecret);
            }

            if ($rowId > 0) {
                QueryUtils::sqlStatementThrowException(
                    'UPDATE module_oe_telehealth_8x8_jitsi
                     SET jaas_app_id = ?, jaas_api_key = ?, jaas_private_key = ?, webhook_secret = ?
                     WHERE id = ?',
                    [$appIdToPersist, $apiKeyToPersist, $privateKeyToPersist, $webhookSecretToPersist, $rowId]
                );
            } else {
                QueryUtils::sqlStatementThrowException(
                    'INSERT INTO module_oe_telehealth_8x8_jitsi
                        (jaas_app_id, jaas_api_key, jaas_private_key, webhook_secret)
                     VALUES (?, ?, ?, ?)',
                    [$appIdToPersist, $apiKeyToPersist, $privateKeyToPersist, $webhookSecretToPersist]
                );
            }

            return true;
        } catch (\Exception $e) {
            $this->logger->error('Error saving JaaS credentials', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Gets the webhook secret from the module settings
     */
    public function getWebhookSecret(): string
    {
        try {
            $sql = 'SELECT webhook_secret FROM module_oe_telehealth_8x8_jitsi LIMIT 1';
            $result = QueryUtils::querySingleRow($sql);
            if (!is_array($result) || empty($result['webhook_secret'])) {
                return '';
            }

            $raw = (string) $result['webhook_secret'];
            try {
                $decrypted = $this->crypto->decryptFromDatabase($raw);
                return is_string($decrypted) ? trim($decrypted) : '';
            } catch (\Throwable $decryptError) {
                $this->logger->error('Error decrypting webhook secret; refusing raw fallback', [
                    'error' => $decryptError->getMessage(),
                ]);
                return '';
            }
        } catch (\Exception $e) {
            $this->logger->error('Error retrieving webhook secret', [
                'error' => $e->getMessage(),
            ]);

            return '';
        }
    }

    /**
     * Saves the webhook secret to the module settings
     */
    public function saveWebhookSecret(string $secret): bool
    {
        return $this->saveJaasCredentials(null, null, null, $secret);
    }


    public function isRecordingEnabled(): bool
    {
        try {
            $result = QueryUtils::querySingleRow(
                'SELECT recording_enabled FROM module_oe_telehealth_8x8_jitsi ORDER BY id ASC LIMIT 1'
            );
            if (!is_array($result)) {
                return false;
            }
            return (int) ($result['recording_enabled'] ?? 0) === 1;
        } catch (\Exception $e) {
            $this->logger->error('Error retrieving recording_enabled setting', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function saveRecordingEnabled(bool $enabled): bool
    {
        try {
            $current = $this->getRawSettingsRow();
            $rowId = isset($current['id']) ? (int) $current['id'] : 0;
            $value = $enabled ? 1 : 0;

            if ($rowId > 0) {
                QueryUtils::sqlStatementThrowException(
                    'UPDATE module_oe_telehealth_8x8_jitsi SET recording_enabled = ? WHERE id = ?',
                    [$value, $rowId]
                );
            } else {
                QueryUtils::sqlStatementThrowException(
                    'INSERT INTO module_oe_telehealth_8x8_jitsi (recording_enabled) VALUES (?)',
                    [$value]
                );
            }
            return true;
        } catch (\Exception $e) {
            $this->logger->error('Error saving recording_enabled setting', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function isTranscriptionEnabled(): bool
    {
        try {
            $result = QueryUtils::querySingleRow(
                'SELECT transcription_enabled FROM module_oe_telehealth_8x8_jitsi ORDER BY id ASC LIMIT 1'
            );
            if (!is_array($result)) {
                return false;
            }
            return (int) ($result['transcription_enabled'] ?? 0) === 1;
        } catch (\Exception $e) {
            $this->logger->error('Error retrieving transcription_enabled setting', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function saveTranscriptionEnabled(bool $enabled): bool
    {
        try {
            $current = $this->getRawSettingsRow();
            $rowId = isset($current['id']) ? (int) $current['id'] : 0;
            $value = $enabled ? 1 : 0;

            if ($rowId > 0) {
                QueryUtils::sqlStatementThrowException(
                    'UPDATE module_oe_telehealth_8x8_jitsi SET transcription_enabled = ? WHERE id = ?',
                    [$value, $rowId]
                );
            } else {
                QueryUtils::sqlStatementThrowException(
                    'INSERT INTO module_oe_telehealth_8x8_jitsi (transcription_enabled) VALUES (?)',
                    [$value]
                );
            }
            return true;
        } catch (\Exception $e) {
            $this->logger->error('Error saving transcription_enabled setting', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getLicenseRow(): array
    {
        try {
            $result = QueryUtils::querySingleRow(
                'SELECT id, billing_email, clinic_name, license_status, license_checked_at,
                        trial_ends_at, license_expires_at, install_uuid_snapshot,
                        stripe_customer_id, checkout_session_id, credential_mode
                 FROM module_oe_telehealth_8x8_jitsi
                 ORDER BY id ASC
                 LIMIT 1'
            );
            return is_array($result) ? $result : [];
        } catch (\Exception $e) {
            $this->logger->error('Error retrieving license row', ['error' => $e->getMessage()]);
            return [];
        }
    }

    public function saveBillingProfile(string $billingEmail, string $clinicName, string $installUuid): bool
    {
        try {
            $current = $this->getRawSettingsRow();
            $rowId = isset($current['id']) ? (int) $current['id'] : 0;
            if ($rowId > 0) {
                QueryUtils::sqlStatementThrowException(
                    'UPDATE module_oe_telehealth_8x8_jitsi
                     SET billing_email = ?, clinic_name = ?, install_uuid_snapshot = ?
                     WHERE id = ?',
                    [$billingEmail, $clinicName, $installUuid, $rowId]
                );
            } else {
                QueryUtils::sqlStatementThrowException(
                    'INSERT INTO module_oe_telehealth_8x8_jitsi
                        (billing_email, clinic_name, install_uuid_snapshot, license_status)
                     VALUES (?, ?, ?, ?)',
                    [$billingEmail, $clinicName, $installUuid, 'unconfigured']
                );
            }
            return true;
        } catch (\Exception $e) {
            $this->logger->error('Error saving billing profile', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * @param array{
     *     install_uuid_snapshot?: string,
     *     trial_ends_at?: string|null,
     *     license_expires_at?: string|null,
     *     stripe_customer_id?: string,
     *     billing_email?: string
     * } $extra
     */
    public function saveLicenseStatus(string $status, array $extra = []): bool
    {
        try {
            $current = $this->getLicenseRow();
            $rowId = isset($current['id']) ? (int) $current['id'] : 0;
            $checkedAt = date('Y-m-d H:i:s');

            $installUuid = $extra['install_uuid_snapshot'] ?? ($current['install_uuid_snapshot'] ?? null);
            $trialEnds = array_key_exists('trial_ends_at', $extra)
                ? $extra['trial_ends_at']
                : ($current['trial_ends_at'] ?? null);
            $expires = array_key_exists('license_expires_at', $extra)
                ? $extra['license_expires_at']
                : ($current['license_expires_at'] ?? null);
            $customerId = array_key_exists('stripe_customer_id', $extra)
                ? $extra['stripe_customer_id']
                : ($current['stripe_customer_id'] ?? null);
            $billingEmail = array_key_exists('billing_email', $extra)
                ? $extra['billing_email']
                : ($current['billing_email'] ?? null);

            if ($rowId > 0) {
                QueryUtils::sqlStatementThrowException(
                    'UPDATE module_oe_telehealth_8x8_jitsi
                     SET license_status = ?,
                         license_checked_at = ?,
                         trial_ends_at = ?,
                         license_expires_at = ?,
                         install_uuid_snapshot = ?,
                         stripe_customer_id = ?,
                         billing_email = COALESCE(?, billing_email)
                     WHERE id = ?',
                    [
                        $status,
                        $checkedAt,
                        $trialEnds,
                        $expires,
                        $installUuid,
                        $customerId,
                        $billingEmail,
                        $rowId,
                    ]
                );
            } else {
                QueryUtils::sqlStatementThrowException(
                    'INSERT INTO module_oe_telehealth_8x8_jitsi
                        (license_status, license_checked_at, trial_ends_at, license_expires_at,
                         install_uuid_snapshot, stripe_customer_id, billing_email)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [
                        $status,
                        $checkedAt,
                        $trialEnds,
                        $expires,
                        $installUuid,
                        $customerId,
                        $billingEmail,
                    ]
                );
            }
            return true;
        } catch (\Exception $e) {
            $this->logger->error('Error saving license status', ['error' => $e->getMessage()]);
            return false;
        }
    }

    public function saveCheckoutSessionId(string $sessionId): bool
    {
        try {
            $current = $this->getRawSettingsRow();
            $rowId = isset($current['id']) ? (int) $current['id'] : 0;
            if ($rowId > 0) {
                QueryUtils::sqlStatementThrowException(
                    'UPDATE module_oe_telehealth_8x8_jitsi SET checkout_session_id = ? WHERE id = ?',
                    [$sessionId, $rowId]
                );
            } else {
                QueryUtils::sqlStatementThrowException(
                    'INSERT INTO module_oe_telehealth_8x8_jitsi (checkout_session_id, license_status) VALUES (?, ?)',
                    [$sessionId, 'checkout_pending']
                );
            }
            return true;
        } catch (\Exception $e) {
            $this->logger->error('Error saving checkout session id', ['error' => $e->getMessage()]);
            return false;
        }
    }


    /**
     * Per-install MHDC API key (C3). Prefer env OE_TELEHEALTH_MHDC_INSTALL_API_KEY.
     */
    public function getMhdcInstallApiKey(): string
    {
        $envValue = trim((string) getenv('OE_TELEHEALTH_MHDC_INSTALL_API_KEY'));
        if ($envValue !== '') {
            return $envValue;
        }
        $this->ensureMhdcInstallApiKeyColumn();
        return $this->decryptSettingValue('mhdc_install_api_key');
    }

    public function hasMhdcInstallApiKey(): bool
    {
        return $this->getMhdcInstallApiKey() !== '';
    }

    public function saveMhdcInstallApiKey(string $secret): bool
    {
        $secret = trim($secret);
        if ($secret === '') {
            return false;
        }
        try {
            $this->ensureMhdcInstallApiKeyColumn();
            $encrypted = $this->crypto->encryptForDatabase($secret);
            $current = $this->getRawSettingsRow();
            $rowId = isset($current['id']) ? (int) $current['id'] : 0;
            if ($rowId > 0) {
                QueryUtils::sqlStatementThrowException(
                    'UPDATE module_oe_telehealth_8x8_jitsi SET mhdc_install_api_key = ? WHERE id = ?',
                    [$encrypted, $rowId]
                );
            } else {
                QueryUtils::sqlStatementThrowException(
                    'INSERT INTO module_oe_telehealth_8x8_jitsi (mhdc_install_api_key, license_status) VALUES (?, ?)',
                    [$encrypted, 'unconfigured']
                );
            }
            return true;
        } catch (\Exception $e) {
            $this->logger->error('Error saving MHDC install API key', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private bool $mhdcInstallKeyColumnEnsured = false;

    private function ensureMhdcInstallApiKeyColumn(): void
    {
        if ($this->mhdcInstallKeyColumnEnsured) {
            return;
        }
        $this->mhdcInstallKeyColumnEnsured = true;
        try {
            QueryUtils::sqlStatementThrowException(
                'ALTER TABLE module_oe_telehealth_8x8_jitsi ADD COLUMN mhdc_install_api_key TEXT NULL',
                []
            );
        } catch (\Throwable $e) {
            // column exists
        }
    }

    public function getCredentialMode(): string
    {
        $row = $this->getLicenseRow();
        $mode = (string) ($row['credential_mode'] ?? 'hosted');
        return $mode === 'local' ? 'local' : 'hosted';
    }

    private function decryptSettingValue(string $columnName): string
    {
        $allowedColumns = [
            'jaas_api_key',
            'jaas_app_id',
            'jaas_private_key',
            'webhook_secret',
            'mhdc_install_api_key',
        ];
        if (!in_array($columnName, $allowedColumns, true)) {
            return '';
        }

        try {
            $sql = "SELECT {$columnName} FROM module_oe_telehealth_8x8_jitsi LIMIT 1";
            $result = QueryUtils::querySingleRow($sql);
            if (!is_array($result) || empty($result[$columnName])) {
                return '';
            }

            $raw = (string) $result[$columnName];
            try {
                $decrypted = $this->crypto->decryptFromDatabase($raw);
                return is_string($decrypted) ? trim($decrypted) : '';
            } catch (\Throwable $decryptError) {
                $this->logger->error('Error decrypting telehealth module setting; refusing raw fallback', [
                    'column' => $columnName,
                    'error' => $decryptError->getMessage(),
                ]);
                return '';
            }
        } catch (\Exception $e) {
            $this->logger->error('Error retrieving telehealth module setting', [
                'column' => $columnName,
                'error' => $e->getMessage(),
            ]);
            return '';
        }
    }

    /**
     * @return array{id?: mixed, jaas_app_id?: mixed, jaas_api_key?: mixed, jaas_private_key?: mixed, webhook_secret?: mixed}
     */
    private function getRawSettingsRow(): array
    {
        try {
            $result = QueryUtils::querySingleRow(
                'SELECT id, jaas_app_id, jaas_api_key, jaas_private_key, webhook_secret, recording_enabled
                 FROM module_oe_telehealth_8x8_jitsi
                 ORDER BY id ASC
                 LIMIT 1'
            );

            return is_array($result) ? $result : [];
        } catch (\Exception $e) {
            $this->logger->error('Error retrieving raw telehealth settings row', ['error' => $e->getMessage()]);
            return [];
        }
    }
}
