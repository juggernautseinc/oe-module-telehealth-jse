<?php

/*
 * @package OpenEMR
 *
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023.
 * @license "All rights reserved"
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi;

use OpenEMR\Common\Session\SessionWrapperFactory;

class BuildRoom
{
    private $session;

    public function __construct()
    {
        $this->session = SessionWrapperFactory::getInstance()->getActiveSession();
    }
    public function uniquePatientRoom(): bool|array|null
    {
	    return sqlQuery("SELECT `uuid` FROM `patient_data` WHERE `pid` = ?", [$this->session->get('pid')]);
    }
    /**
     * Cryptographically random local room id (not derived from pid/DOB).
     */
    public function createMeetingId(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function getPatientInfo(): bool|array|null
    {
        return sqlQuery("SELECT `fname`, `lname`, `email` from `patient_data` WHERE `pid` = ?", [$this->session->get('pid')]);
    }

}
