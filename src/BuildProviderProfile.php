<?php

/*
 * @package OpenEMR
 *
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023.
 * @license "All rights reserved"
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi;

use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Common\Session\SessionWrapperFactory;

class BuildProviderProfile
{
    private $session;
    private $globals;
    private $authUserId;


    public function providerFetchDetails(): bool|array|null
    {
        $this->session = SessionWrapperFactory::getInstance()->getActiveSession();
	    return sqlQuery("SELECT `email`, `fname`, `lname` FROM `users` WHERE `id` = ?", [(int)$this->session->get('authUserID')]);
    }
}
