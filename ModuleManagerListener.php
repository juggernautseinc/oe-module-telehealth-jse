<?php

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Core\AbstractModuleActionListener;

/**
 * Class to be called from Laminas Module Manager for reporting management actions.
 * Example is if the module is enabled, disabled or unregistered etc.
 *
 * The class is in the Laminas "Installer\Controller" namespace.
 * Currently, register isn't supported of which support should be a part of install.
 * If an error needs to be reported to user, return description of error.
 * However, whatever action trapped here has already occurred in Manager.
 * Catch any exceptions because chances are they will be overlooked in Laminas module.
 * Report them in the return value.
 *
 * @package   OpenEMR Modules
 * @link      https://www.open-emr.org
 */
class ModuleManagerListener extends AbstractModuleActionListener
{
    public function __construct()
    {
        parent::__construct();
    }
    /**
     * @param        $methodName
     * @param        $modId
     * @param string $currentActionStatus
     * @return string On method success a $currentAction status should be returned or error string.
     */

    public function moduleManagerAction($methodName, $modId, string $currentActionStatus = 'Success'): string
    {
        if (method_exists(self::class, $methodName)) {
            return self::$methodName($modId, $currentActionStatus);
        } else {
            // no reason to report action method is missing.
            return $currentActionStatus;
        }
    }
    /**
     * Required method to return namespace
     * If namespace isn't provided return empty
     * and register namespace at top of this script..
     *
     * @return string
     */

    public static function getModuleNamespace(): string
    {
        // Module Manager will register this namespace.
        return 'Juggernaut\\Modules\\OeTelehealth8x8Jitsi\\';
    }
    /**
     * Required method to return this class object
     * so it will be instantiated in Laminas Manager.
     *
     * @return ModuleManagerListener
     */

    public static function initListenerSelf(): ModuleManagerListener
    {
        return new self();
    }
    /**
     * @param $modId
     * @param $currentActionStatus
     * @return string
     */

    private function install($modId, string $currentActionStatus): string
    {
        return $currentActionStatus;
    }
    /**
     * @param $modId
     * @param $currentActionStatus
     * @return string
     */
    private function help_requested($modId, string $currentActionStatus): string
    {
        // must call a script that implements a dialog to show help.
        // I can't find a way to override the Lamina's UI except using a dialog.
        if (file_exists(__DIR__ . '/show_help.php')) {
            include __DIR__ . '/show_help.php';
        }
        return $currentActionStatus;
    }

    /**
     * @param $modId
     * @param $currentActionStatus
     * @return string
     */
    private function preenable($modId, string $currentActionStatus): string
    {
        return $currentActionStatus;
    }
    /**
     * @param $modId
     * @param $currentActionStatus
     * @return string
     */

    private function enable($modId, string $currentActionStatus): string
    {
        return $currentActionStatus;
    }
    /**
     * @param $modId
     * @param $currentActionStatus
     * @return string
     */

    private function disable($modId, string $currentActionStatus): string
    {
        return $currentActionStatus;
    }
    /**
     * @param $modId
     * @param $currentActionStatus
     * @return string
     */

    private function unregister($modId, string $currentActionStatus): string
    {
        try {
            QueryUtils::sqlStatementThrowException('DROP TABLE IF EXISTS `module_oe_telehealth_patient_presence`');
            QueryUtils::sqlStatementThrowException('DROP TABLE IF EXISTS `module_oe_telehealth_recordings`');
            QueryUtils::sqlStatementThrowException('DROP TABLE IF EXISTS `module_oe_telehealth_8x8_jitsi`');
            return $currentActionStatus;
        } catch (\Throwable $throwable) {
            error_log('oe-telehealth-8x8-jitsi unregister cleanup failed: ' . $throwable->getMessage());
            return 'Cleanup failed: ' . $throwable->getMessage();
        }
    }
    /**
     * @param $modId
     * @param $currentActionStatus
     * @return string
     */

    private function install_sql($modId, string $currentActionStatus): string
    {
        return $currentActionStatus;
    }
    /**
     * @param $modId
     * @param $currentActionStatus
     * @return string
     */

    private function upgrade_sql($modId, string $currentActionStatus): string
    {
        return $currentActionStatus;
    }

    /**
     * @param $modId
     * @param $currentActionStatus
     * @return string
     */
    private function reset_module($modId, string $currentActionStatus): string
    {
        return $currentActionStatus;
    }
}
