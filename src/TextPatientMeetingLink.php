<?php

/**
 * @deprecated Use PatientInviteService for invites. Kept as a thin safe SMS helper.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi;

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Exception\TelehealthPatientInviteException;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\PatientInviteService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModulePaths;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\PublicBaseUrl;

class TextPatientMeetingLink
{
    private string $patientCellphone;
    private string $roomToken;

    public function __construct(string $patientCellphone, string $roomToken)
    {
        $this->patientCellphone = trim($patientCellphone);
        $this->roomToken = trim($roomToken);
    }

    public function textLink(): void
    {
        if ($this->patientCellphone === '' || $this->roomToken === '') {
            throw new TelehealthPatientInviteException(
                xl('Phone number and meeting room are required to text a telehealth link.')
            );
        }

        $invite = new PatientInviteService();
        if (!$invite->isValidRoomTokenFormat($this->roomToken) || !$invite->isKnownRoomToken($this->roomToken)) {
            throw new TelehealthPatientInviteException(xl('Invalid telehealth meeting room.'));
        }

        $senderClass = 'Juggernaut\App\Controllers\SendTelemedicineMessage';
        if (!class_exists($senderClass)) {
            throw new TelehealthPatientInviteException(
                xl('Texting module is not available. Install and configure a compatible texting module.')
            );
        }

        $message = $this->buildMessage();
        /** @var object $link */
        $link = new $senderClass();
        $link->outBoundTelemedicineMessage($this->patientCellphone, $message);
    }

    private function buildMessage(): string
    {
        $base = PublicBaseUrl::resolve();
        $path = ModulePaths::modulePublicWebPath();
        $url = $base . $path . '/patient.php?q=' . rawurlencode($this->roomToken);
        return 'Join your telehealth session: ' . $url;
    }
}
