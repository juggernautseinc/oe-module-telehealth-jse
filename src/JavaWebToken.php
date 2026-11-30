<?php

/**
 * package   OpenEMR
 * link      http://www.open-emr.org
 * author    Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023.
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi;

$moduleVendorAutoload = dirname(__FILE__, 2) . '/vendor/autoload.php';
if (is_readable($moduleVendorAutoload)) {
    require_once $moduleVendorAutoload;
}

use Firebase\JWT\JWT;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthConfigurationException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthLicenseException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\LicenseService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\MhdcClient;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\MhdcClientInterface;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;

class JavaWebToken
{
    private const USER_AVATAR_URL = '';
    private const LIVESTREAMING_IS_ENABLED = false;
    private const OUTBOUND_IS_ENABLED = false;
    private const EXP_DELAY_SEC_PROVIDER = 5400;
    private const EXP_DELAY_SEC_PATIENT = 3600;
    private const NBF_DELAY_SEC = 0;

    private string $mode;
    private string $privateKey = '';
    private string $apiKey = '';
    private string $appId = '';
    private bool $recordingEnabled;
    private bool $transcriptionEnabled;
    private ?MhdcClientInterface $mhdcClient;
    private LicenseService $licenseService;

    /** @var array{jwt: string, app_id: string, room: string, expires_at?: int}|null */
    private ?array $hostedTokenCache = null;

    public function __construct(
        ?ModuleSettings $settings = null,
        ?MhdcClientInterface $mhdcClient = null,
        ?LicenseService $licenseService = null
    ) {
        $settings = $settings ?? new ModuleSettings();
        $this->mhdcClient = $mhdcClient;
        $this->licenseService = $licenseService ?? new LicenseService($settings, $mhdcClient);
        $this->recordingEnabled = $settings->isRecordingEnabled();
        $this->transcriptionEnabled = $settings->isTranscriptionEnabled();
        $this->mode = $settings->getCredentialMode();

        if ($this->mode === 'local') {
            $this->apiKey = $settings->getJaasApiKey();
            $this->appId = $settings->getJaasAppId();
            $key = $settings->getJaasPrivateKey();

            if ($this->apiKey === '') {
                throw new TelehealthConfigurationException('Missing JaaS API key configuration.');
            }
            if ($this->appId === '') {
                throw new TelehealthConfigurationException('Missing JaaS app ID configuration.');
            }
            if (trim($key) === '') {
                throw new TelehealthConfigurationException('Missing JaaS private key configuration.');
            }
            $this->privateKey = $key;
            return;
        }

        // Hosted mode: JWT minting happens on MHDC; no local private key required.
        $this->mhdcClient = $this->mhdcClient ?? new MhdcClient();
        // appId filled on first mint
        $this->appId = '';
    }

    public function isRecordingEnabled(): bool
    {
        return $this->recordingEnabled;
    }

    public function getAppId(): string
    {
        if ($this->appId !== '') {
            return $this->appId;
        }
        if ($this->mode === 'hosted' && $this->hostedTokenCache !== null) {
            return (string) $this->hostedTokenCache['app_id'];
        }
        return $this->appId;
    }

    /**
     * Effective room name for the Jitsi iframe (may be namespaced by MHDC in hosted mode).
     */
    public function getResolvedRoom(string $requestedRoom): string
    {
        if ($this->mode === 'hosted' && $this->hostedTokenCache !== null) {
            return (string) ($this->hostedTokenCache['room'] ?? $requestedRoom);
        }
        return $requestedRoom;
    }

    public function createJaasToken(
        string $apiKey,
        string $appId,
        string $userEmail,
        string $userName,
        bool $userIsModerator,
        string $room,
        string $userAvatarUrl,
        string $userId,
        bool $liveStreamingEnabled,
        bool $recordingEnabled,
        bool $outboundEnabled,
        bool $transcriptionEnabled,
        int $expDelay,
        int $nbfDelay,
        string $privateKey
    ): string {
        $payload = [
            'iss' => 'chat',
            'aud' => 'jitsi',
            'exp' => time() + $expDelay,
            'nbf' => time() - $nbfDelay,
            'room' => $room,
            'sub' => $appId,
            'context' => [
                'user' => [
                    'moderator' => $userIsModerator ? 'true' : 'false',
                    'email' => $userEmail,
                    'name' => $userName,
                    'avatar' => $userAvatarUrl,
                    'id' => $userId,
                ],
                'features' => [
                    'recording' => $recordingEnabled ? 'true' : 'false',
                    'livestreaming' => $liveStreamingEnabled ? 'true' : 'false',
                    'transcription' => $transcriptionEnabled ? 'true' : 'false',
                    'outbound-call' => $outboundEnabled ? 'true' : 'false',
                ],
            ],
        ];

        return JWT::encode($payload, $privateKey, 'RS256', $apiKey);
    }

    public function buildToken(
        string $email,
        string $username,
        bool $isModerator,
        string $room
    ): string {
        if ($this->mode === 'hosted') {
            return $this->buildHostedToken($email, $username, $isModerator, $room);
        }

        $userId = substr(hash('sha256', $email . '|' . $room), 0, 24);
        $exp = $isModerator ? self::EXP_DELAY_SEC_PROVIDER : self::EXP_DELAY_SEC_PATIENT;

        return $this->createJaasToken(
            $this->apiKey,
            $this->appId,
            $email,
            $username,
            $isModerator,
            $room,
            self::USER_AVATAR_URL,
            $userId,
            self::LIVESTREAMING_IS_ENABLED,
            $this->recordingEnabled,
            self::OUTBOUND_IS_ENABLED,
            $this->transcriptionEnabled,
            $exp,
            self::NBF_DELAY_SEC,
            $this->privateKey
        );
    }

    private function buildHostedToken(
        string $email,
        string $username,
        bool $isModerator,
        string $room
    ): string {
        if ($this->mhdcClient === null) {
            throw new TelehealthConfigurationException('Hosted JaaS client is not available.');
        }

        try {
            $response = $this->mhdcClient->mintMeetingToken([
                'install_uuid' => $this->licenseService->getInstallUuid(),
                'room' => $room,
                'user_email' => $email,
                'user_name' => $username,
                'is_moderator' => $isModerator,
                'features' => [
                    'recording' => $this->recordingEnabled,
                    'livestreaming' => self::LIVESTREAMING_IS_ENABLED,
                    'transcription' => $this->transcriptionEnabled,
                    'outbound' => self::OUTBOUND_IS_ENABLED,
                ],
                'expires_in' => $isModerator ? self::EXP_DELAY_SEC_PROVIDER : self::EXP_DELAY_SEC_PATIENT,
            ]);
        } catch (TelehealthLicenseException $e) {
            throw new TelehealthConfigurationException(
                'Unable to obtain hosted meeting token: ' . $e->getMessage(),
                0,
                $e
            );
        }

        $jwt = (string) ($response['jwt'] ?? '');
        $appId = (string) ($response['app_id'] ?? '');
        if ($jwt === '' || $appId === '') {
            throw new TelehealthConfigurationException('Hosted meeting token response incomplete.');
        }

        $this->appId = $appId;
        $this->hostedTokenCache = [
            'jwt' => $jwt,
            'app_id' => $appId,
            'room' => (string) ($response['room'] ?? $room),
            'expires_at' => (int) ($response['expires_at'] ?? 0),
        ];

        return $jwt;
    }
}
