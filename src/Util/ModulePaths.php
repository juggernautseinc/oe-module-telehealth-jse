<?php

/**
 * Resolve module and OpenEMR paths without fragile dirname depth guesses.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Util;

final class ModulePaths
{
    public static function moduleRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function moduleDirectoryName(): string
    {
        return basename(self::moduleRoot());
    }

    /**
     * Absolute filesystem path to OpenEMR globals.php.
     */
    public static function globalsPath(): string
    {
        // module: interface/modules/custom_modules/{name}
        // globals: interface/globals.php → 3 levels up from module root is interface/
        $candidates = [
            dirname(self::moduleRoot(), 3) . '/globals.php',
            dirname(self::moduleRoot(), 4) . '/interface/globals.php',
        ];
        if (!empty($GLOBALS['fileroot'])) {
            array_unshift($candidates, rtrim((string) $GLOBALS['fileroot'], '/') . '/interface/globals.php');
        }
        foreach ($candidates as $path) {
            if (is_readable($path)) {
                return $path;
            }
        }
        return $candidates[0];
    }

    public static function moduleVendorAutoload(): string
    {
        return self::moduleRoot() . '/vendor/autoload.php';
    }

    /**
     * Web path prefix to module public/ (includes leading slash, no trailing).
     */
    public static function modulePublicWebPath(?string $webroot = null): string
    {
        $webroot = rtrim((string) ($webroot ?? ($GLOBALS['webroot'] ?? '')), '/');
        $relative = '/interface/modules/custom_modules/' . self::moduleDirectoryName() . '/public';
        return ($webroot !== '' ? $webroot : '') . $relative;
    }
}
