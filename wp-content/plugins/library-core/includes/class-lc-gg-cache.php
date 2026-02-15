<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Core GG cache helper (canonical).
 */

class LC_GG_Cache {
    public static function build_cache_key($source, $url, $headers) {
        $header_string = '';
        if (is_array($headers) && !empty($headers)) {
            $header_string = wp_json_encode($headers);
        }
        return 'gg_api_' . md5($source . '|' . $url . '|' . $header_string);
    }

    public static function get_cache_dir() {
        $uploads = wp_upload_dir();
        if (empty($uploads['basedir'])) {
            return '';
        }
        return trailingslashit($uploads['basedir']) . 'glass-government-api/cache';
    }

    public static function ensure_cache_dir(&$error) {
        $error = '';
        $dir = self::get_cache_dir();
        if ($dir === '') {
            $error = 'Uploads directory not available.';
            return '';
        }
        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
        }
        if (!is_dir($dir)) {
            $error = 'Cache directory unavailable.';
            return '';
        }

        $index = trailingslashit($dir) . 'index.php';
        if (!file_exists($index)) {
            @file_put_contents($index, "<?php\n// Silence.\n");
        }

        $htaccess = trailingslashit($dir) . '.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }

        return $dir;
    }

    public static function write_file($cache_key, $body, &$error) {
        $error = '';
        $dir = self::ensure_cache_dir($error);
        if ($dir === '') {
            return '';
        }

        $filename = trailingslashit($dir) . $cache_key . '.json.gz';
        $encoded = gzencode((string) $body);
        if ($encoded === false) {
            $error = 'Failed to gzip payload.';
            return '';
        }

        $result = @file_put_contents($filename, $encoded, LOCK_EX);
        if ($result === false) {
            $error = 'Failed to write cache file.';
            return '';
        }

        return $filename;
    }

    public static function read_file($path, &$error) {
        $error = '';
        if ($path === '' || !file_exists($path)) {
            $error = 'Cache file missing.';
            return '';
        }

        $contents = @file_get_contents($path);
        if ($contents === false) {
            $error = 'Cache file unreadable.';
            return '';
        }

        $decoded = gzdecode($contents);
        if ($decoded === false) {
            $error = 'Cache file decode failed.';
            return '';
        }

        return $decoded;
    }
}
