<?php

// phpcs:ignoreFile

/**
 * Stand-in for wp-admin/includes/file.php. The bootstrap copies it to
 * ABSPATH so that, as in WordPress, wp_tempnam() exists only after the
 * plugin loads that file itself (WP-Cron requests never load it).
 */

declare(strict_types=1);

function wp_tempnam(string $name = ''): string
{
    $dir = WP::$root . '/tmp';
    wp_mkdir_p($dir);
    $file = $dir . '/' . $name . bin2hex(random_bytes(4)) . '.tmp';
    touch($file);
    return $file;
}
