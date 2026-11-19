<?php

/**
 * Ensure local media paths stay under the intended storage directory.
 *
 * @package Juggernaut\Modules\OeTelehealth8x8Jitsi
 */

declare(strict_types=1);

namespace Juggernaut\Modules\OeTelehealth8x8Jitsi\Security;

final class StoragePathGuard
{
    /**
     * Return realpath of $path only if it is inside $storageDir.
     */
    public static function resolveContainedPath(string $storageDir, string $path): ?string
    {
        $storageDir = rtrim($storageDir, DIRECTORY_SEPARATOR);
        if ($storageDir === '' || $path === '') {
            return null;
        }

        if (!is_dir($storageDir)) {
            return null;
        }

        $root = realpath($storageDir);
        if ($root === false) {
            return null;
        }

        // Allow relative file names stored in DB
        if (!str_contains($path, DIRECTORY_SEPARATOR) && !str_contains($path, '/') && !str_contains($path, '\\')) {
            $path = $root . DIRECTORY_SEPARATOR . $path;
        }

        $real = realpath($path);
        if ($real === false || !is_readable($real) || !is_file($real)) {
            return null;
        }

        $rootPrefix = $root . DIRECTORY_SEPARATOR;
        if ($real === $root || !str_starts_with($real, $rootPrefix)) {
            return null;
        }

        return $real;
    }
}
