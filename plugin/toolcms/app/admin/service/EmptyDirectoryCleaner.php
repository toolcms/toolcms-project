<?php

namespace plugin\toolcms\app\admin\service;

/**
 * Clean empty folders under a directory.
 *
 * Only directories containing no files are deleted; directories with files, symlinks and the root itself are kept.
 */
class EmptyDirectoryCleaner
{
    /**
     * @param string $root Root directory to clean; the root itself is never deleted.
     * @param string[] $preserve Relative directories to keep, e.g. ['upload'].
     * @return int Number of empty directories deleted.
     */
    public static function clean(string $root, array $preserve = []): int
    {
        $rootReal = realpath($root);
        if ($rootReal === false || !is_dir($rootReal)) {
            return 0;
        }
        $rootReal = rtrim(str_replace('\\', '/', $rootReal), '/');

        $preserved = [];
        foreach ($preserve as $path) {
            $path = trim(str_replace('\\', '/', (string)$path), '/');
            if ($path !== '') {
                $preserved[$path] = true;
            }
        }

        return self::cleanDirectory($rootReal, $rootReal, $preserved);
    }

    /**
     * @param array<string, bool> $preserved
     */
    protected static function cleanDirectory(string $dir, string $root, array $preserved): int
    {
        if (is_link($dir) || !is_dir($dir)) {
            return 0;
        }

        $removed = 0;
        $entries = @scandir($dir);
        if ($entries === false) {
            return 0;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $removed += self::cleanDirectory($path, $root, $preserved);
            }
        }

        if ($dir === $root) {
            return $removed;
        }

        $relative = ltrim(substr($dir, strlen($root)), '/');
        foreach ($preserved as $path => $_) {
            if ($relative === $path || str_starts_with($relative, $path . '/')) {
                return $removed;
            }
        }

        $entries = @scandir($dir);
        if ($entries === false || array_diff($entries, ['.', '..']) !== []) {
            return $removed;
        }

        if (@rmdir($dir)) {
            $removed++;
        }

        return $removed;
    }
}
