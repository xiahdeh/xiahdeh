<?php

namespace Modules\Core\Support;

/**
 * URL of a module asset published to public/modules/<slug>/ by `xiahdeh:assets`,
 * versioned with the file's modification time (long cache, instant busting).
 */
final class Assets
{
    public static function url(string $module, string $file): string
    {
        $relative = "modules/{$module}/{$file}";
        $path = public_path($relative);
        $version = is_file($path) ? filemtime($path) : 0;

        return asset($relative).($version ? '?v='.$version : '');
    }
}
