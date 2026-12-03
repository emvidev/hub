<?php

namespace App\Support;

use Illuminate\Support\Str;

class HubVersion
{
    public static function version(): string
    {
        return (string) config('hub.version', '1.0.0');
    }

    public static function revision(): ?string
    {
        $path = base_path('REVISION');

        if (! is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim(strtok($raw, "\r\n") ?: '');

        return $trimmed !== '' ? Str::limit($trimmed, 16, '') : null;
    }

    public static function full(): string
    {
        $revision = self::revision();

        return $revision !== null
            ? 'Hub '.self::version().' · '.$revision
            : 'Hub '.self::version();
    }

    public static function versionAndBuild(): string
    {
        $revision = self::revision();

        return $revision !== null
            ? self::version().' · '.$revision
            : self::version();
    }

    public static function publicLabel(): string
    {
        return 'Hub '.self::version();
    }
}
