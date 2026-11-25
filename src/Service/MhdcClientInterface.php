<?php

/**
 * Client contract for MyHealthDataConnect license and meeting APIs.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Service;

interface MhdcClientInterface
{
    /**
     * Start Stripe Checkout Session for telehealth subscription trial.
     *
     * @param array{
     *     install_uuid: string,
     *     billing_email: string,
     *     clinic_name: string,
     *     success_url: string,
     *     cancel_url: string,
     *     module_version?: string,
     *     site_hostname?: string
     * } $payload
     * @return array{checkout_url: string, checkout_session_id?: string}
     */
    public function startCheckout(array $payload): array;

    /**
     * @return array{
     *     allowed: bool,
     *     status: string,
     *     trial_end?: string|null,
     *     current_period_end?: string|null,
     *     customer_email?: string|null,
     *     subscription_id?: string|null,
     *     stripe_customer_id?: string|null
     * }
     */
    public function getLicenseStatus(string $installUuid): array;

    /**
     * @return array{portal_url: string}
     */
    public function createBillingPortal(string $installUuid, string $returnUrl): array;

    /**
     * Mint a short-lived hosted JaaS JWT (master keys stay on MHDC).
     *
     * @param array{
     *     install_uuid: string,
     *     room: string,
     *     user_email?: string,
     *     user_name?: string,
     *     is_moderator?: bool,
     *     features?: array{recording?: bool, livestreaming?: bool, transcription?: bool, outbound?: bool}
     * } $payload
     * @return array{jwt: string, app_id: string, room: string, expires_at: int, allowed?: bool, status?: string}
     */
    public function mintMeetingToken(array $payload): array;

    /**
     * Sync admin-enabled provider seat quantity to MHDC/Stripe (next invoice).
     *
     * @param array{
     *     install_uuid: string,
     *     seat_quantity: int,
     *     provider_user_ids?: list<int>
     * } $payload
     * @return array{ok?: bool, seat_quantity?: int, subscription_id?: string|null}
     */
    public function syncSeats(array $payload): array;

    /**
     * @return array{install_api_key?: string, has_install_credential?: bool, rotated?: bool}
     */
    public function claimInstallCredential(string $installUuid, bool $rotate = false): array;
}

