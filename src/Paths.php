<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt;

/**
 * The protected directory for pending suggestions.
 *
 * Pending files live outside the uploads tree until a person accepts them,
 * so offload and CDN plugins never see an unreviewed image and the file has
 * no public URL. Previews are served through an authenticated REST route.
 */
final class Paths
{
    /** The directory that holds the per-site private directories on multisite. */
    public static function private_base(): string
    {
        $base = Constants::get('FFP_PRIVATE_DIR');
        if (!is_string($base) || $base === '') {
            $base = WP_CONTENT_DIR . '/ffp-private';
        }
        return rtrim($base, '/\\');
    }

    public static function private_dir(): string
    {
        $base = self::private_base();
        if (is_multisite()) {
            $base .= '/site-' . get_current_blog_id();
        }
        $dir = apply_filters('ffp_private_dir', $base);
        return is_string($dir) && $dir !== '' ? rtrim($dir, '/\\') : $base;
    }

    /**
     * Create the directory with deny files for Apache and IIS. Fails closed:
     * a directory inside the uploads tree, or one whose deny files cannot be
     * written, is refused and nothing is stored.
     */
    public static function ensure_private_dir(): string
    {
        $dir = self::private_dir();
        if (str_contains(wp_normalize_path($dir), '/../') || str_ends_with(wp_normalize_path($dir), '/..')) {
            throw new \RuntimeException('The private directory path must not contain "..".');
        }
        $uploads = wp_upload_dir(null, false);
        $base = is_array($uploads) && isset($uploads['basedir']) && is_string($uploads['basedir']) ? $uploads['basedir'] : '';
        if ($base !== '' && self::inside(rtrim(wp_normalize_path($dir), '/') . '/', rtrim(wp_normalize_path($base), '/') . '/')) {
            throw new \RuntimeException('The private directory must be outside the uploads directory.');
        }
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            throw new \RuntimeException('Cannot create the private directory.');
        }
        $files = [
            '.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
            'index.php' => "<?php\n// Silence is golden.\n",
            'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
        ];
        foreach ($files as $name => $body) {
            $path = $dir . '/' . $name;
            if (!file_exists($path) && file_put_contents($path, $body) !== strlen($body)) {
                throw new \RuntimeException('Cannot write ' . $name . ' in the private directory.');
            }
        }
        return $dir;
    }

    /**
     * True for a file directly in the private directory with a name this
     * plugin generates. Anything else (a "..", a sub-directory, a foreign
     * name) is not treated as private, so it is never streamed or deleted.
     */
    public static function is_private(string $path): bool
    {
        if ($path === '') {
            return false;
        }
        $path = wp_normalize_path($path);
        $dir = rtrim(wp_normalize_path(self::private_dir()), '/');
        return dirname($path) === $dir && self::valid_name(basename($path));
    }

    /** The shape of every name random_name() makes. */
    public static function valid_name(string $name): bool
    {
        return preg_match('/^ffp-[0-9a-f]{16}\.(png|jpg|webp)$/D', $name) === 1;
    }

    private static function inside(string $path, string $dir): bool
    {
        return strncmp($path, $dir, strlen($dir)) === 0;
    }

    /** A random, non-guessable file name (case 56). */
    public static function random_name(string $ext): string
    {
        return 'ffp-' . bin2hex(random_bytes(8)) . '.' . $ext;
    }

    /**
     * Move a pending file into the uploads tree. Returns the new path.
     */
    public static function publish(string $private_path, int $time, string $mime = ''): string
    {
        $name = basename($private_path);
        if (!self::is_private($private_path) || !is_file($private_path) || is_link($private_path)) {
            throw new \RuntimeException('Not a pending file of this plugin.');
        }
        // The bytes, not the name, decide: re-sniff before anything enters uploads.
        $head = file_get_contents($private_path, false, null, 0, 16);
        $kind = is_string($head) ? ImageChecker::sniff($head) : null;
        $ext = (string) pathinfo($name, PATHINFO_EXTENSION);
        $expected = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];
        if ($kind === null || $kind !== $ext || ($mime !== '' && $expected[$kind] !== $mime)) {
            throw new \RuntimeException('The pending file is not the image type it claims to be.');
        }
        $uploads = wp_upload_dir(gmdate('Y/m', $time));
        if (!empty($uploads['error'])) {
            throw new \RuntimeException('Uploads directory is not writable.');
        }
        $dir = (string) $uploads['path'];
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            throw new \RuntimeException('Cannot create the uploads directory.');
        }
        $name = wp_unique_filename($dir, $name);
        $target = $dir . '/' . $name;
        if (!rename($private_path, $target)) {
            if (!copy($private_path, $target)) {
                throw new \RuntimeException('Cannot move the file into uploads.');
            }
            unlink($private_path);
        }
        return $target;
    }

    /**
     * wp_uninitialize_site: remove a deleted site's private directory, which
     * is outside the uploads tree that core removes with the site.
     *
     * @param mixed $site WP_Site.
     */
    public static function on_uninitialize_site($site): void
    {
        $id = is_object($site) && isset($site->blog_id) ? (int) $site->blog_id : (is_object($site) && isset($site->id) ? (int) $site->id : 0);
        if ($id <= 0) {
            return;
        }
        switch_to_blog($id);
        try {
            self::remove_private_dir();
        } finally {
            restore_current_blog();
        }
    }

    /**
     * Remove the site-<id> private directories of sites that no longer
     * exist (multisite uninstall). Only the default layout under
     * private_base() is swept.
     *
     * @param list<int> $site_ids Sites that exist.
     */
    public static function remove_orphan_private_dirs(array $site_ids): void
    {
        $base = self::private_base();
        $dirs = glob($base . '/site-*', GLOB_ONLYDIR);
        foreach (is_array($dirs) ? $dirs : [] as $dir) {
            if (preg_match('/^site-([0-9]+)$/D', basename($dir), $m) === 1 && !in_array((int) $m[1], $site_ids, true) && !is_link($dir)) {
                self::remove_tree($dir);
            }
        }
    }

    /** Remove the private directory tree (uninstall). */
    public static function remove_private_dir(): void
    {
        self::remove_tree(self::private_dir());
    }

    private static function remove_tree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($dir);
    }
}
