<?php

/*
 * @package OpenEMR
 *
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * Copyright (c) 2023.
 * @license "All rights reserved"
 */

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi;

use Juggernaut\Modules\OeTelehealth8x8Jitsi\Service\ProviderAccessService;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Util\ModulePaths;
use OpenEMR\Events\PatientDemographics\RenderEvent;
use OpenEMR\Events\Core\ScriptFilterEvent;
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
        $this->eventDispatcher->addListener(MenuEvent::MENU_UPDATE, [$this, 'addTelehealthTranscriptsMenuItem']);
        $this->eventDispatcher->addListener(ScriptFilterEvent::EVENT_NAME, [$this, 'addFlowBoardScripts']);
    }

    private function modulePublicPath(): string
    {
        $webroot = (string) ($this->globals->get('webroot') ?? ($GLOBALS['webroot'] ?? ''));
        return ModulePaths::modulePublicWebPath($webroot);
    }

    public function renderTelehealthButton(RenderEvent $event): void
    {
        $providerAccess = new ProviderAccessService();
        if (!$providerAccess->canStartMeeting()) {
            return;
        }

        $pid = $this->session->get('pid') ?? "''";
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $full_domain = $protocol . $host;
        $this->registerPatientTrackerScript();

        $modulePublic = $this->modulePublicPath();
        echo '<script src="' . attr($modulePublic . '/js/patient_presence_tracker.js') . '"></script>';
        ?>
        <script>
            let tnavbar = document.querySelector('#myNavbar');
            if (!tnavbar) {
                console.error('Telehealth button could not find #myNavbar');
            }
            let domain = <?php echo json_encode($full_domain); ?>;
            let telehealthModulePublic = <?php echo json_encode($modulePublic); ?>;
            let tbuttonTitle = <?php echo json_encode(xl('Direct Telehealth')); ?>;
            let tele = document.createElement("div");
            let patientPid = <?php echo json_encode((string) $pid); ?>;

            document.addEventListener('DOMContentLoaded', function() {
                tele.id = "direct";
                tele.innerHTML = '<button class="btn btn-warning ml-2 d-inline-block" id="directconnectelehealth" data-pid="' + patientPid + '">' + tbuttonTitle + '</button>';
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
                const readyUrl = domain + telehealthModulePublic + '/api/session_ready.php?pid=' + encodeURIComponent(patientPid);
                fetch(readyUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                    .then(function (r) { return r.json().then(function (d) { return { okHttp: r.ok, d: d }; }); })
                    .then(function (res) {
                        if (!res.okHttp || !res.d || !res.d.ok) {
                            window.alert((res.d && res.d.message) ? res.d.message : 'Cannot start telehealth session yet. Patient must be arrived and have an active encounter.');
                            return;
                        }
                        window.open(domain + telehealthModulePublic + '/index.php?patient_id=' + encodeURIComponent(patientPid));
                    })
                    .catch(function (err) {
                        console.error(err);
                        window.alert('Unable to verify telehealth start conditions.');
                    });
                return false;
            }
        </script>
        <?php
    }

    private function registerPatientTrackerScript(): void
    {
        $script_name = $_SERVER['SCRIPT_NAME'] ?? '';
        $is_patient_tracker = (stripos($script_name, 'patient_tracker.php') !== false);
        if (!$is_patient_tracker && isset($_SERVER['REQUEST_URI'])) {
            $is_patient_tracker = (stripos($_SERVER['REQUEST_URI'], 'patient_tracker.php') !== false);
        }

        $is_main_page = false;
        if (isset($_SERVER['REQUEST_URI'])) {
            foreach (['/interface/main/main.php', '/interface/main/tabs/main.php'] as $path) {
                if (stripos($_SERVER['REQUEST_URI'], $path) !== false) {
                    $is_main_page = true;
                    break;
                }
            }
        }

        $modulePublic = $this->modulePublicPath();
        if ($is_main_page) {
            echo '<script src="' . attr($this->versionedPublicJs('patient_presence_tracker.js')) . '"></script>';
        }
        if ($is_patient_tracker) {
            echo '<script src="' . attr($this->versionedPublicJs('flowboard_invite_helpers.js')) . '"></script>';
            echo '<script src="' . attr($this->versionedPublicJs('patient_tracker_button.js')) . '"></script>';
        }
    }

    public function addFlowBoardScripts(ScriptFilterEvent $event): void
    {
        $pageName = method_exists($event, 'getPageName') ? (string) $event->getPageName() : '';
        $scriptPath = '';
        if (defined('OpenEMR\\Events\\Core\\ScriptFilterEvent::CONTEXT_ARGUMENT_SCRIPT_NAME')) {
            $scriptPath = (string) ($event->getContextArgument(ScriptFilterEvent::CONTEXT_ARGUMENT_SCRIPT_NAME) ?? '');
        }

        $isFlowBoard = (
            $pageName === 'patient_tracker.php'
            || str_ends_with($scriptPath, '/patient_tracker/patient_tracker.php')
            || str_contains($scriptPath, 'patient_tracker.php')
        );
        if (!$isFlowBoard) {
            return;
        }

        $providerAccess = new ProviderAccessService();
        if (!$providerAccess->canStartMeeting()) {
            return;
        }

        $scripts = $event->getScripts();
        $scripts[] = $this->versionedPublicJs('flowboard_invite_helpers.js');
        $scripts[] = $this->versionedPublicJs('patient_tracker_button.js');
        $event->setScripts($scripts);
    }

    /**
     * Public JS URL with mtime cache-buster so Flow Board never keeps a gated click handler.
     */
    private function versionedPublicJs(string $file): string
    {
        $web = $this->modulePublicPath() . '/js/' . ltrim($file, '/');
        $fs = dirname(__DIR__) . '/public/js/' . ltrim($file, '/');
        $ver = is_file($fs) ? (string) filemtime($fs) : (string) time();
        return $web . '?v=' . rawurlencode($ver);
    }

    public function addTelehealthSettingsMenuItem(MenuEvent $event): MenuEvent
    {
        return $this->appendModulesMenuItem(
            $event,
            'tele8x8settings',
            xlt('Telehealth Settings'),
            $this->modulePublicPath() . '/settings.php',
            ['admin', 'super']
        );
    }

    public function addTelehealthRecordingsMenuItem(MenuEvent $event): MenuEvent
    {
        return $this->appendModulesMenuItem(
            $event,
            'tele8x8recordings',
            xlt('Telehealth Recordings'),
            $this->modulePublicPath() . '/recordings.php',
            ['admin', 'super']
        );
    }

    public function addTelehealthTranscriptsMenuItem(MenuEvent $event): MenuEvent
    {
        return $this->appendModulesMenuItem(
            $event,
            'teletranscripts',
            xlt('Telehealth Transcripts'),
            $this->modulePublicPath() . '/transcripts.php',
            ['admin', 'super']
        );
    }

    /**
     * @param list<string> $aclReq
     */
    private function appendModulesMenuItem(MenuEvent $event, string $menuId, string $label, string $url, array $aclReq): MenuEvent
    {
        $menu = $event->getMenu();
        $menuItem = new \stdClass();
        $menuItem->requirement = 0;
        $menuItem->target = 'mod';
        $menuItem->menu_id = $menuId;
        $menuItem->label = $label;
        $menuItem->url = $url;
        $menuItem->children = [];
        $menuItem->acl_req = $aclReq;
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
