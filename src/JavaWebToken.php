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
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModuleSettings;

class JavaWebToken
{
    private const USER_AVATAR_URL = '';
    private const LIVESTREAMING_IS_ENABLED = true;
    private const OUTBOUND_IS_ENABLED = false;
    private const TRANSCRIPTION_IS_ENABLED = false;
    private const EXP_DELAY_SEC = 7200;
    private const NBF_DELAY_SEC = 0;

    private string $privateKey;
    private string $apiKey;
    private string $appId;
    private bool $recordingEnabled;

    public function __construct(?ModuleSettings $settings = null)
    {
        $settings = $settings ?? new ModuleSettings();

        $this->apiKey = $settings->getJaasApiKey();
        $this->appId = $settings->getJaasAppId();

        if ($this->apiKey === '') {
            throw new TelehealthConfigurationException('Missing JaaS API key configuration.');
        }

        if ($this->appId === '') {
            throw new TelehealthConfigurationException('Missing JaaS app ID configuration.');
        }

        $key = $settings->getJaasPrivateKey();
        if (trim($key) === '') {
            throw new TelehealthConfigurationException('Missing JaaS private key configuration.');
        }

        $this->privateKey = $key;
        $this->recordingEnabled = $settings->isRecordingEnabled();
    }

    public function isRecordingEnabled(): bool
    {
        return $this->recordingEnabled;
    }

    public function getAppId(): string
    {
        return $this->appId;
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
        $userId = substr(hash('sha256', $email . '|' . $room), 0, 24);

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
            self::TRANSCRIPTION_IS_ENABLED,
            self::EXP_DELAY_SEC,
            self::NBF_DELAY_SEC,
            $this->privateKey
        );
    }
}
