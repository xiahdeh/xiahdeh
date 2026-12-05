<?php

namespace Modules\Admin\Domain\Support;

/** A size in bytes written for people: 512 KB, 3.4 MB, 1.2 GB. */
final class FileSize
{
    public static function format(int|float $bytes): string
    {
        $bytes = max(0, (float) $bytes);
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 1).' GB';
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1).' MB';
        }

        return $bytes <= 0 ? '0 KB' : max(1, (int) round($bytes / 1024)).' KB';
    }
}
