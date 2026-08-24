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
    public function createMeetingId(): string
    {
        $newmeetingid = sqlQuery("select DOB from patient_data where pid = ?", [$this->session->get('pid')]);
        return md5($newmeetingid['DOB'] . $this->session->get('pid'));
    }

    public function getPatientInfo(): bool|array|null
    {
        return sqlQuery("SELECT `fname`, `lname`, `email` from `patient_data` WHERE `pid` = ?", [$this->session->get('pid')]);
    }

}
