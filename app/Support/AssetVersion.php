<?php

namespace App\Support;

/**
 * A number that changes when the app's own scripts / styles change (their newest file time).
 * Pages open by AJAX without reloading the scripts; when this differs from the one the browser
 * started with, the page is loaded in full so the new scripts are used (public/js/payroll-ajax.js).
 */
class AssetVersion
{
    private static ?string $version = null;

    public static function current(): string
    {
        if (self::$version === null) {
            $files = array_merge(glob(public_path('js/*.js')) ?: [], glob(public_path('css/*.css')) ?: []);
            self::$version = (string) ($files ? max(array_map('filemtime', $files)) : 0);
        }

        return self::$version;
    }
}
