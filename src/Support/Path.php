<?php

namespace MeghdadFadaee\LaravelFtpDeploy\Support;

final class Path
{
    public static function normalizeRelative(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = preg_replace('#/+#', '/', $path) ?: $path;

        return trim($path, '/');
    }

    public static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:[\/\\\\]/', $path) === 1;
    }

    public static function absoluteFromBase(string $path): string
    {
        if (self::isAbsolute($path)) {
            return str_replace('\\', '/', $path);
        }

        return str_replace('\\', '/', base_path(self::normalizeRelative($path)));
    }

    public static function relativeToRoot(string $root, string $path): string
    {
        return self::normalizeRelative(substr(str_replace('\\', '/', $path), strlen($root)));
    }
}
