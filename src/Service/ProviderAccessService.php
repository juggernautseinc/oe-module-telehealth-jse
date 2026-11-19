<?php

/**
 * Telehealth provider seat access: authorized OpenEMR providers enabled by admin.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Service;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Common\Session\SessionWrapperFactory;
use Psr\Log\LoggerInterface;

class ProviderAccessService
{
    public const SEAT_UNIT_PRICE = 28.75;

    private LoggerInterface $logger;

    public function __construct(?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new SystemLogger();
    }

    /**
     * Current session user id, or 0.
     */
    public function getCurrentUserId(): int
    {
        try {
            $session = SessionWrapperFactory::getInstance()->getActiveSession();
            return (int) ($session->get('authUserID') ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * users.authorized = 1 only (no extra ACL).
     */
    public function isAuthorizedProvider(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $row = QueryUtils::querySingleRow(
                'SELECT `authorized` FROM `users` WHERE `id` = ? AND (`active` = 1 OR `active` IS NULL) LIMIT 1',
                [$userId]
            );
            return is_array($row) && (int) ($row['authorized'] ?? 0) === 1;
        } catch (\Throwable $e) {
            $this->logger->error('Provider authorized check failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Admin enabled this user for telehealth seats.
     */
    public function isTelehealthEnabled(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $row = QueryUtils::querySingleRow(
                'SELECT `enabled` FROM `module_oe_telehealth_providers`
                 WHERE `user_id` = ? AND `enabled` = 1 LIMIT 1',
                [$userId]
            );
            return is_array($row);
        } catch (\Throwable $e) {
            // Schema may not be applied yet — fail closed for launch.
            $this->logger->error('Telehealth enabled check failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * May start a provider video conference (moderator launch).
     */
    public function canStartMeeting(?int $userId = null): bool
    {
        $userId = $userId ?? $this->getCurrentUserId();
        return $this->isAuthorizedProvider($userId) && $this->isTelehealthEnabled($userId);
    }

    /**
     * Deny message for launch gate.
     */
    public function getLaunchDeniedMessage(): string
    {
        return xl(
            'Only authorized providers who are enabled for telehealth can start a meeting. '
            . 'Ask an administrator to enable your provider seat under Telehealth Settings.'
        );
    }

    /**
     * @return list<array{
     *   user_id: int,
     *   username: string,
     *   fname: string,
     *   lname: string,
     *   authorized: int,
     *   telehealth_enabled: bool
     * }>
     */
    public function listAuthorizedProviders(): array
    {
        try {
            $rows = QueryUtils::fetchRecords(
                'SELECT u.id AS user_id, u.username, u.fname, u.lname, u.authorized,
                        COALESCE(p.enabled, 0) AS telehealth_enabled
                 FROM `users` u
                 LEFT JOIN `module_oe_telehealth_providers` p ON p.user_id = u.id
                 WHERE u.authorized = 1
                   AND (u.active = 1 OR u.active IS NULL)
                   AND (u.username IS NOT NULL AND u.username != \'\')
                 ORDER BY u.lname ASC, u.fname ASC'
            ) ?: [];
        } catch (\Throwable $e) {
            $this->logger->error('listAuthorizedProviders failed', ['error' => $e->getMessage()]);
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'user_id' => (int) ($row['user_id'] ?? 0),
                'username' => (string) ($row['username'] ?? ''),
                'fname' => (string) ($row['fname'] ?? ''),
                'lname' => (string) ($row['lname'] ?? ''),
                'authorized' => (int) ($row['authorized'] ?? 0),
                'telehealth_enabled' => (int) ($row['telehealth_enabled'] ?? 0) === 1,
            ];
        }
        return $out;
    }

    /**
     * @return list<int>
     */
    public function getEnabledProviderIds(): array
    {
        try {
            $rows = QueryUtils::fetchRecords(
                'SELECT p.user_id
                 FROM `module_oe_telehealth_providers` p
                 INNER JOIN `users` u ON u.id = p.user_id
                 WHERE p.enabled = 1
                   AND u.authorized = 1
                   AND (u.active = 1 OR u.active IS NULL)'
            ) ?: [];
        } catch (\Throwable $e) {
            $this->logger->error('getEnabledProviderIds failed', ['error' => $e->getMessage()]);
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            if (is_array($row) && !empty($row['user_id'])) {
                $ids[] = (int) $row['user_id'];
            }
        }
        return $ids;
    }

    public function getEnabledSeatCount(): int
    {
        return count($this->getEnabledProviderIds());
    }

    /**
     * Quantity for Stripe Checkout / subscription (at least 1 when starting).
     */
    public function getBillingSeatQuantity(): int
    {
        return max(1, $this->getEnabledSeatCount());
    }

    /**
     * Replace enabled seats with the given authorized provider user ids.
     *
     * @param list<int|string> $enabledUserIds
     */
    public function saveEnabledProviders(array $enabledUserIds, ?int $adminUserId = null): int
    {
        $adminUserId = $adminUserId ?? $this->getCurrentUserId();
        $wanted = [];
        foreach ($enabledUserIds as $id) {
            $uid = (int) $id;
            if ($uid > 0 && $this->isAuthorizedProvider($uid)) {
                $wanted[$uid] = $uid;
            }
        }

        try {
            // Disable everyone first, then enable selection (preserves history rows).
            QueryUtils::sqlStatementThrowException(
                'UPDATE `module_oe_telehealth_providers` SET `enabled` = 0'
            );

            foreach ($wanted as $uid) {
                $existing = QueryUtils::querySingleRow(
                    'SELECT id FROM `module_oe_telehealth_providers` WHERE user_id = ? LIMIT 1',
                    [$uid]
                );
                if (is_array($existing) && !empty($existing['id'])) {
                    QueryUtils::sqlStatementThrowException(
                        'UPDATE `module_oe_telehealth_providers`
                         SET `enabled` = 1, `enabled_at` = NOW(), `enabled_by` = ?
                         WHERE `user_id` = ?',
                        [$adminUserId > 0 ? $adminUserId : null, $uid]
                    );
                } else {
                    QueryUtils::sqlStatementThrowException(
                        'INSERT INTO `module_oe_telehealth_providers`
                            (`user_id`, `enabled`, `enabled_at`, `enabled_by`)
                         VALUES (?, 1, NOW(), ?)',
                        [$uid, $adminUserId > 0 ? $adminUserId : null]
                    );
                }
            }

            return count($wanted);
        } catch (\Throwable $e) {
            $this->logger->error('saveEnabledProviders failed', ['error' => $e->getMessage()]);
            throw $e;
        }
    }
}
