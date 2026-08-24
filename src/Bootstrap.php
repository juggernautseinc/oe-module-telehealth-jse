<?php

/*
 * @package OpenEMR
 *
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023.
 * @license "All rights reserved"
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi;

use OpenEMR\Events\PatientDemographics\RenderEvent;
use OpenEMR\Menu\MenuEvent;
use Symfony\Component\EventDispatcher\EventDispatcher;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Core\OEGlobalsBag;
class Bootstrap
{
    private $session;
    private $globals;

    private $eventDispatcher;

    public function __construct(EventDispatcher $dispatcher)
    {
        $this->eventDispatcher = $dispatcher;
        $this->session = SessionWrapperFactory::getInstance()->getActiveSession();
        $this->globals = OEGlobalsBag::getInstance();
    }

    public function subscribeToEvents(): void
    {
        $this->eventDispatcher->addListener(RenderEvent::EVENT_RENDER_POST_PAGELOAD, [$this, 'renderTelehealthButton']);
        $this->eventDispatcher->addListener(MenuEvent::MENU_UPDATE, [$this, 'addTelehealthSettingsMenuItem']);
        $this->eventDispatcher->addListener(MenuEvent::MENU_UPDATE, [$this, 'addTelehealthRecordingsMenuItem']);
    }


    public function renderTelehealthButton(RenderEvent $event): void
    {
        if (!$this->isModuleEnabled('oe-telehealth-8x8-jitsi')) {
            //return;
        }
        $pid = $this->session->get('pid') ?? "''";
        // Determine the protocol (http or https)
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';

        // Get the host name (domain)
        $host = $_SERVER['HTTP_HOST'];

        // Construct the full domain with the protocol
        $full_domain = $protocol . $host;

        // Check if we're on the patient tracker page and load our script if needed
        $this->registerPatientTrackerScript();

        ?>
        <script>
            let tnavbar = document.querySelector('#myNavbar');
            if (!tnavbar) {
                console.error('Telehealth button could not find #myNavbar');
            }
            let domain = '<?php echo $full_domain; ?>';
            let webroot = '<?php echo $GLOBALS['webroot']; ?>';
            let tbuttonTitle = '<?php echo xlt('Direct Telehealth') ?>';
            let tele = document.createElement("div");

            document.addEventListener('DOMContentLoaded', function() {
                tele.id = "direct";
                tele.innerHTML = '<button class="btn btn-warning ml-2 d-inline-block" id="directconnectelehealth">' + tbuttonTitle + '</button>';
                tnavbar.appendChild(tele);

                document
                    .getElementById('directconnectelehealth')
                    .addEventListener('click', function (e){
                        e.preventDefault();
                        telehealth();
                    });
            });

            function telehealth() {
                top.restoreSession();
                window.open(
                    domain + webroot + '/interface/modules/custom_modules/oe-telehealth-8x8-jitsi/public/index.php?patient_id=' + <?php echo $pid; ?>
                );
                return false;
            }

        </script>
        <?php
    }

    /**
     * Register JavaScript files for specific pages
     * @return void
     */
    private function registerPatientTrackerScript(): void
    {
        // More reliable way to detect patient tracker page - check script name directly
        $script_name = $_SERVER['SCRIPT_NAME'] ?? '';
        $is_patient_tracker = (stripos($script_name, 'patient_tracker.php') !== false);

        // Alternative check for REQUEST_URI
        if (!$is_patient_tracker && isset($_SERVER['REQUEST_URI'])) {
            $is_patient_tracker = (stripos($_SERVER['REQUEST_URI'], 'patient_tracker.php') !== false);
        }

        // Check if this is the dashboard page (where we want to show patient presence)
        $is_main_page = false;
        if (isset($_SERVER['REQUEST_URI'])) {
            // Main dashboard locations
            $dashboard_paths = ['/interface/main/main.php', '/interface/main/tabs/main.php'];
            foreach ($dashboard_paths as $path) {
                if (stripos($_SERVER['REQUEST_URI'], $path) !== false) {
                    $is_main_page = true;
                    break;
                }
            }
        }
        
        // Register our patient presence tracker script if we're on the main dashboard
        if ($is_main_page) {
            $moduleDir = $GLOBALS['webroot'] . '/interface/modules/custom_modules/oe-telehealth-8x8-jitsi';
            echo '<script src="' . $moduleDir . '/public/js/patient_presence_tracker.js"></script>';
        }

        // Original patient tracker script registration code
        if ($is_patient_tracker) {
            $moduleDir = $GLOBALS['webroot'] . '/interface/modules/custom_modules/oe-telehealth-8x8-jitsi';
            echo '<script src="' . $moduleDir . '/public/js/patient_tracker_button.js"></script>';
        }
    }

    /**
     * @param string $string
     * @return bool
     */
    private function isModuleEnabled(string $string)
    {
        return (bool) $this->eventDispatcher->hasListeners($string);
    }

    /**
     * Inject Telehealth Settings under Modules menu.
     */
    public function addTelehealthSettingsMenuItem(MenuEvent $event): MenuEvent
    {
        $menu = $event->getMenu();

        $menuItem = new \stdClass();
        $menuItem->requirement = 0;
        $menuItem->target = 'mod';
        $menuItem->menu_id = 'tele8x8settings';
        $menuItem->label = xlt('8x8 Telehealth Settings');
        $menuItem->url = '/interface/modules/custom_modules/oe-telehealth-8x8-jitsi/public/settings.php';
        $menuItem->children = [];
        $menuItem->acl_req = ['admin', 'super'];
        $menuItem->global_req = [];

        foreach ($menu as $item) {
            if (($item->menu_id ?? '') !== 'modimg') {
                continue;
            }

            if (empty($item->children) || !is_array($item->children)) {
                $item->children = [];
            }

            foreach ($item->children as $existingChild) {
                if (($existingChild->url ?? '') === $menuItem->url) {
                    $event->setMenu($menu);
                    return $event;
                }
            }

            $item->children[] = $menuItem;
            break;
        }

        $event->setMenu($menu);
        return $event;
    }

    /**
     * Inject Telehealth Recordings under Modules menu.
     */
    public function addTelehealthRecordingsMenuItem(MenuEvent $event): MenuEvent
    {
        $menu = $event->getMenu();

        $menuItem = new \stdClass();
        $menuItem->requirement = 0;
        $menuItem->target = 'mod';
        $menuItem->menu_id = 'tele8x8recordings';
        $menuItem->label = xlt('8x8 Telehealth Recordings');
        $menuItem->url = '/interface/modules/custom_modules/oe-telehealth-8x8-jitsi/public/recordings.php';
        $menuItem->children = [];
        $menuItem->acl_req = ['patients', 'docs'];
        $menuItem->global_req = [];

        foreach ($menu as $item) {
            if (($item->menu_id ?? '') !== 'modimg') {
                continue;
            }

            if (empty($item->children) || !is_array($item->children)) {
                $item->children = [];
            }

            foreach ($item->children as $existingChild) {
                if (($existingChild->url ?? '') === $menuItem->url) {
                    $event->setMenu($menu);
                    return $event;
                }
            }

            $item->children[] = $menuItem;
            break;
        }

        $event->setMenu($menu);
        return $event;
    }
}
