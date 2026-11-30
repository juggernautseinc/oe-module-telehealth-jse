<?php

/**
 * Telehealth subscription license orchestration (MHDC + local cache).
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Service;

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthLicenseException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;
use OpenEMR\Common\Uuid\UniqueInstallationUuid;
use OpenEMR\Common\Logging\SystemLogger;
use Psr\Log\LoggerInterface;

class LicenseService
{
    public const STATUS_UNCONFIGURED = 'unconfigured';
    public const STATUS_CHECKOUT_PENDING = 'checkout_pending';
    public const STATUS_TRIALING = 'trialing';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAST_DUE = 'past_due';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_CHECK_FAILED = 'check_failed';

    /** Fail closed if status older than this many seconds when MHDC unreachable. */
    private const STALE_GRACE_SECONDS = 129600; // 36 hours

    private ModuleSettings $settings;
    private MhdcClientInterface $client;
    private LoggerInterface $logger;

    public function __construct(
        ?ModuleSettings $settings = null,
        ?MhdcClientInterface $client = null,
        ?LoggerInterface $logger = null
    ) {
        $this->settings = $settings ?? new ModuleSettings();
        $this->client = $client ?? new MhdcClient();
        $this->logger = $logger ?? new SystemLogger();
    }

    public function getInstallUuid(): string
    {
        return UniqueInstallationUuid::getUniqueInstallationUuid();
    }

    public const TRIAL_DAYS_TOTAL = 14;
    public const PRECHARGE_NOTICE_DAYS = 2;

    /**
     * @return array{
     *     status: string,
     *     status_label: string,
     *     billing_email: string,
     *     clinic_name: string,
     *     trial_ends_at: string|null,
     *     license_expires_at: string|null,
     *     license_checked_at: string|null,
     *     install_uuid: string,
     *     stripe_customer_id: string,
     *     checkout_session_id: string,
     *     credential_mode: string,
     *     allowed: bool,
     *     smtp_configured: bool,
     *     trial_days_total: int,
     *     trial_days_remaining: int|null,
     *     seconds_remaining: int|null,
     *     days_until_charge: int|null,
     *     precharge_notice_due: bool,
     *     trial_percent_remaining: int|null,
     *     show_paywall_form: bool,
     *     is_trialing: bool,
     *     is_active: bool
     * }
     */
    public function getLicenseViewModel(): array
    {
        $row = $this->settings->getLicenseRow();
        $status = (string) ($row['license_status'] ?? self::STATUS_UNCONFIGURED);
        if ($status === '') {
            $status = self::STATUS_UNCONFIGURED;
        }

        $trialEndsAt = $row['trial_ends_at'] ?? null;
        $licenseExpiresAt = $row['license_expires_at'] ?? null;
        $countdown = $this->buildCountdown($status, is_string($trialEndsAt) ? $trialEndsAt : null);

        $allowed = $this->isMeetingAllowed();
        $showPaywallForm = !$allowed
            || in_array($status, [
                self::STATUS_UNCONFIGURED,
                self::STATUS_CHECKOUT_PENDING,
                self::STATUS_CANCELED,
                self::STATUS_INACTIVE,
                self::STATUS_CHECK_FAILED,
                self::STATUS_PAST_DUE,
            ], true);

        return [
            'status' => $status,
            'status_label' => $this->statusLabel($status),
            'billing_email' => (string) ($row['billing_email'] ?? ''),
            'clinic_name' => (string) ($row['clinic_name'] ?? ''),
            'trial_ends_at' => $trialEndsAt,
            'license_expires_at' => $licenseExpiresAt,
            'license_checked_at' => $row['license_checked_at'] ?? null,
            'install_uuid' => (string) ($row['install_uuid_snapshot'] ?? $this->getInstallUuid()),
            'stripe_customer_id' => (string) ($row['stripe_customer_id'] ?? ''),
            'checkout_session_id' => (string) ($row['checkout_session_id'] ?? ''),
            'credential_mode' => (string) ($row['credential_mode'] ?? 'hosted'),
            'allowed' => $allowed,
            'smtp_configured' => $this->isSmtpConfigured(),
            'trial_days_total' => self::TRIAL_DAYS_TOTAL,
            'trial_days_remaining' => $countdown['trial_days_remaining'],
            'seconds_remaining' => $countdown['seconds_remaining'],
            'days_until_charge' => $countdown['days_until_charge'],
            'precharge_notice_due' => $countdown['precharge_notice_due'],
            'trial_percent_remaining' => $countdown['trial_percent_remaining'],
            'show_paywall_form' => $showPaywallForm,
            'is_trialing' => $status === self::STATUS_TRIALING,
            'is_active' => $status === self::STATUS_ACTIVE,
        ];
    }

    public function isMeetingAllowed(): bool
    {
        $row = $this->settings->getLicenseRow();
        $status = (string) ($row['license_status'] ?? self::STATUS_UNCONFIGURED);
        if (!in_array($status, [self::STATUS_ACTIVE, self::STATUS_TRIALING], true)) {
            return false;
        }

        $checkedAt = (string) ($row['license_checked_at'] ?? '');
        if ($checkedAt === '') {
            return false;
        }

        $checkedTs = strtotime($checkedAt);
        if ($checkedTs === false) {
            return false;
        }

        return (time() - $checkedTs) <= self::STALE_GRACE_SECONDS;
    }

    public function isSmtpConfigured(): bool
    {
        if (!class_exists('\\MyMailer', false)) {
            $postmaster = dirname(__DIR__, 5) . '/library/classes/postmaster.php';
            // When running from module path: interface/modules/custom_modules/mod/src/Service -> 5 levels is interface?
            // Prefer OE fileroot if available.
            if (!empty($GLOBALS['fileroot']) && is_readable($GLOBALS['fileroot'] . '/library/classes/postmaster.php')) {
                require_once $GLOBALS['fileroot'] . '/library/classes/postmaster.php';
            }
        }

        if (!class_exists('\\MyMailer')) {
            return false;
        }

        return \MyMailer::isConfigured();
    }

    /**
     * Persist billing profile and redirect admin to Stripe Checkout via MHDC.
     *
     * @return string Absolute checkout URL
     */
    public function startCheckout(string $billingEmail, string $clinicName, string $successUrl, string $cancelUrl): string
    {
        $billingEmail = trim($billingEmail);
        $clinicName = trim($clinicName);
        if ($billingEmail === '' || !filter_var($billingEmail, FILTER_VALIDATE_EMAIL)) {
            throw new TelehealthLicenseException('A valid billing email is required.');
        }
        if ($clinicName === '') {
            throw new TelehealthLicenseException('Clinic name is required.');
        }

        $installUuid = $this->getInstallUuid();
        $this->settings->saveBillingProfile($billingEmail, $clinicName, $installUuid);
        $this->settings->saveLicenseStatus(self::STATUS_CHECKOUT_PENDING, [
            'install_uuid_snapshot' => $installUuid,
        ]);

        $moduleVersion = '1.3.0';
        $versionFile = dirname(__DIR__, 2) . '/version.php';
        if (is_readable($versionFile)) {
            $v_major = $v_minor = $v_patch = $v_tag = '';
            include $versionFile;
            $moduleVersion = trim("$v_major.$v_minor.$v_patch" . (string) $v_tag, '.');
        }

        $providerAccess = new ProviderAccessService();
        $seatQuantity = $providerAccess->getBillingSeatQuantity();

        $response = $this->client->startCheckout([
            'install_uuid' => $installUuid,
            'billing_email' => $billingEmail,
            'clinic_name' => $clinicName,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'module_version' => $moduleVersion,
            'site_hostname' => $_SERVER['HTTP_HOST'] ?? '',
            'seat_quantity' => $seatQuantity,
        ]);

        $sessionId = (string) ($response['checkout_session_id'] ?? '');
        if ($sessionId !== '') {
            $this->settings->saveCheckoutSessionId($sessionId);
        }

        return (string) $response['checkout_url'];
    }

    /**
     * Pull latest status from MHDC and cache locally.
     */
    public function refreshLicenseStatus(): array
    {
        $installUuid = $this->getInstallUuid();
        try {
            $remote = $this->client->getLicenseStatus($installUuid);
        } catch (TelehealthLicenseException $e) {
            $this->logger->error('License status refresh failed', ['error' => $e->getMessage()]);
            $this->settings->saveLicenseStatus(self::STATUS_CHECK_FAILED, [
                'install_uuid_snapshot' => $installUuid,
            ]);
            throw $e;
        }

        $status = $this->normalizeStatus((string) ($remote['status'] ?? self::STATUS_INACTIVE));
        if (!empty($remote['allowed']) && !in_array($status, [self::STATUS_ACTIVE, self::STATUS_TRIALING], true)) {
            // Prefer explicit allowed flag when MHDC sends it with a generic status.
            $status = self::STATUS_ACTIVE;
        }
        if (isset($remote['allowed']) && $remote['allowed'] === false) {
            if (in_array($status, [self::STATUS_ACTIVE, self::STATUS_TRIALING], true)) {
                $status = self::STATUS_INACTIVE;
            }
        }

        $extra = [
            'install_uuid_snapshot' => $installUuid,
            'trial_ends_at' => $this->normalizeDateTime($remote['trial_end'] ?? null),
            'license_expires_at' => $this->normalizeDateTime($remote['current_period_end'] ?? null),
            'stripe_customer_id' => (string) ($remote['stripe_customer_id'] ?? ''),
        ];
        if (!empty($remote['customer_email'])) {
            $extra['billing_email'] = (string) $remote['customer_email'];
        }

        $this->settings->saveLicenseStatus($status, $extra);

        // Keep Stripe seat quantity aligned with admin-enabled providers (next invoice).
        try {
            $this->syncProviderSeats();
        } catch (\Throwable $e) {
            $this->logger->error('Seat sync after license refresh failed', ['error' => $e->getMessage()]);
        }

        $view = $this->getLicenseViewModel();

        // Prefer live MHDC countdown when provided.
        if (array_key_exists('trial_days_remaining', $remote) && $remote['trial_days_remaining'] !== null) {
            $view['trial_days_remaining'] = (int) $remote['trial_days_remaining'];
        }
        if (array_key_exists('seconds_remaining', $remote) && $remote['seconds_remaining'] !== null) {
            $view['seconds_remaining'] = (int) $remote['seconds_remaining'];
            if ($view['trial_days_total'] > 0 && $view['seconds_remaining'] !== null) {
                $totalSeconds = self::TRIAL_DAYS_TOTAL * 86400;
                $view['trial_percent_remaining'] = max(
                    0,
                    min(100, (int) round(($view['seconds_remaining'] / $totalSeconds) * 100))
                );
            }
        }
        if (array_key_exists('days_until_charge', $remote) && $remote['days_until_charge'] !== null) {
            $view['days_until_charge'] = (int) $remote['days_until_charge'];
        }
        if (array_key_exists('precharge_notice_due', $remote)) {
            $view['precharge_notice_due'] = (bool) $remote['precharge_notice_due'];
        }

        return $view;
    }

    public function createBillingPortalUrl(string $returnUrl): string
    {
        $installUuid = $this->getInstallUuid();
        $response = $this->client->createBillingPortal($installUuid, $returnUrl);
        return (string) $response['portal_url'];
    }

    /**
     * Push current admin-enabled seat count to MHDC for Stripe quantity (no immediate proration).
     *
     * @return array{ok?: bool, seat_quantity?: int}
     */
    public function syncProviderSeats(): array
    {
        $access = new ProviderAccessService();
        $ids = $access->getEnabledProviderIds();
        $quantity = max(1, count($ids));

        return $this->client->syncSeats([
            'install_uuid' => $this->getInstallUuid(),
            'seat_quantity' => $quantity,
            'provider_user_ids' => $ids,
        ]);
    }

    /**
     * Soft-refresh from MHDC when local cache is empty/stale/pending (best-effort).
     */
    public function maybeRefreshOnPageLoad(): array
    {
        $view = $this->getLicenseViewModel();
        $shouldRefresh = in_array($view['status'], [
            self::STATUS_CHECKOUT_PENDING,
            self::STATUS_CHECK_FAILED,
            self::STATUS_TRIALING,
            self::STATUS_ACTIVE,
        ], true);

        $checkedAt = (string) ($view['license_checked_at'] ?? '');
        $checkedTs = $checkedAt !== '' ? strtotime($checkedAt) : false;
        $stale = $checkedTs === false || (time() - $checkedTs) > 300; // 5 minutes

        if ($shouldRefresh && $stale) {
            try {
                return $this->refreshLicenseStatus();
            } catch (\Throwable $e) {
                $this->logger->error('Background license refresh failed', ['error' => $e->getMessage()]);
            }
        }

        return $view;
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_UNCONFIGURED => 'Not subscribed',
            self::STATUS_CHECKOUT_PENDING => 'Checkout in progress',
            self::STATUS_TRIALING => 'Free trial active',
            self::STATUS_ACTIVE => 'Subscription active',
            self::STATUS_PAST_DUE => 'Payment past due',
            self::STATUS_CANCELED => 'Canceled',
            self::STATUS_INACTIVE => 'Inactive',
            self::STATUS_CHECK_FAILED => 'Status check failed',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    /**
     * @return array{
     *     trial_days_remaining: int|null,
     *     seconds_remaining: int|null,
     *     days_until_charge: int|null,
     *     precharge_notice_due: bool,
     *     trial_percent_remaining: int|null
     * }
     */
    private function buildCountdown(string $status, ?string $trialEndsAt): array
    {
        $result = [
            'trial_days_remaining' => null,
            'seconds_remaining' => null,
            'days_until_charge' => null,
            'precharge_notice_due' => false,
            'trial_percent_remaining' => null,
        ];

        if ($status !== self::STATUS_TRIALING || $trialEndsAt === null || $trialEndsAt === '') {
            return $result;
        }

        $endTs = strtotime($trialEndsAt);
        if ($endTs === false) {
            return $result;
        }

        $seconds = max(0, $endTs - time());
        $daysRemaining = (int) ceil($seconds / 86400);
        $daysUntilCharge = (int) floor($seconds / 86400);
        $totalSeconds = self::TRIAL_DAYS_TOTAL * 86400;
        $percent = $totalSeconds > 0
            ? max(0, min(100, (int) round(($seconds / $totalSeconds) * 100)))
            : null;

        return [
            'trial_days_remaining' => $daysRemaining,
            'seconds_remaining' => $seconds,
            'days_until_charge' => $daysUntilCharge,
            'precharge_notice_due' => $daysUntilCharge <= self::PRECHARGE_NOTICE_DAYS && $seconds > 0,
            'trial_percent_remaining' => $percent,
        ];
    }

    private function normalizeStatus(string $status): string
    {
        $status = strtolower(trim($status));
        $allowed = [
            self::STATUS_UNCONFIGURED,
            self::STATUS_CHECKOUT_PENDING,
            self::STATUS_TRIALING,
            self::STATUS_ACTIVE,
            self::STATUS_PAST_DUE,
            self::STATUS_CANCELED,
            self::STATUS_INACTIVE,
            self::STATUS_CHECK_FAILED,
        ];
        if (in_array($status, $allowed, true)) {
            return $status;
        }
        // Stripe-ish aliases
        return match ($status) {
            'trial' => self::STATUS_TRIALING,
            'paid', 'complete' => self::STATUS_ACTIVE,
            'unpaid', 'incomplete', 'incomplete_expired' => self::STATUS_INACTIVE,
            default => self::STATUS_INACTIVE,
        };
    }

    private function normalizeDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return date('Y-m-d H:i:s', (int) $value);
        }
        $ts = strtotime((string) $value);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }
}
