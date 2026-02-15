<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Core GG fetcher (canonical).
 */

class LC_GG_Fetcher {
    public function fetch($request, $url, $headers, $options = array()) {
        $start = microtime(true);
        $force = !empty($options['force']);

        $meta = LC_GG_Meta::build_base($request, $url);
        $cache_key = LC_GG_Cache::build_cache_key($request['source'], $url, $headers);
        $meta['cache']['key'] = $cache_key;

        // Enforce read-only WP in production: only Generic adapter is allowed.
        $source = $request['source'] ?? 'generic';
        if ($source !== 'generic' && !lc_gg_upstream_enabled()) {
            $meta['store']['decision'] = 'none';
            $meta['store']['reason'] = 'policy_denied';
            $meta['error']['summary'] = 'Upstream adapters are disabled in this environment.';
            return array(
                'ok' => false,
                'error' => $meta['error']['summary'],
                'meta' => $meta,
            );
        }

        if (!$force) {
            $cached = get_transient($cache_key);
            if (is_array($cached) && !empty($cached['meta'])) {
                $cached_meta = $cached['meta'];
                $storage = $cached['storage'] ?? 'none';
                if ($storage === 'file' && !empty($cached['path'])) {
                    $error = '';
                    $body = LC_GG_Cache::read_file($cached['path'], $error);
                    if ($body !== '') {
                        $decoded = $this->maybe_decode($body, $cached_meta['content_type'] ?? '');
                        $cached_meta['cache']['hit'] = true;
                        $cached_meta['cache']['store'] = 'file';
                        $cached_meta['cache']['key'] = $cache_key;
                        $cached_meta['cache']['ttl_seconds'] = $request['ttl'] ?? null;
                        $cached_meta['cache']['age_seconds'] = $this->calculate_age($cached_meta);

                        return array(
                            'ok' => true,
                            'data' => $decoded,
                            'meta' => $cached_meta,
                        );
                    }

                    if (function_exists('gg_api_add_warning')) {
                        gg_api_add_warning($cached_meta['endpoint_key'] ?? 'global', 'cache_file_missing', 'Cached file missing; refetching.');
                    }
                }
            }
        }

        $args = array(
            'timeout' => 15,
            'redirection' => 3,
            'headers' => $headers,
        );

        $response = wp_remote_get($url, $args);
        LC_GG_Meta::set_fetch_timing($meta, $start);

        if (is_wp_error($response)) {
            $meta['store']['decision'] = 'none';
            $meta['store']['reason'] = 'fetch_failed';
            $meta['error']['summary'] = LC_GG_Meta::sanitize_error_summary($response->get_error_message());
            $meta['error']['detail'] = $response->get_error_message();
            return array(
                'ok' => false,
                'error' => $meta['error']['summary'],
                'meta' => $meta,
            );
        }

        $status = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $content_type = wp_remote_retrieve_header($response, 'content-type');
        $bytes = strlen((string) $body);
        $sha256 = hash('sha256', (string) $body);

        $meta['http_status'] = $status;
        $meta['content_type'] = $content_type;
        $meta['bytes'] = $bytes;
        $meta['integrity']['sha256'] = $sha256;
        $meta['integrity']['sha256_truncated'] = LC_GG_Meta::truncate_sha($sha256);

        if ($status < 200 || $status >= 300) {
            $meta['store']['decision'] = 'none';
            $meta['store']['reason'] = 'fetch_failed';
            $meta['error']['summary'] = 'Upstream returned HTTP ' . $status . '.';
            return array(
                'ok' => false,
                'error' => $meta['error']['summary'],
                'meta' => $meta,
            );
        }

        $mode = lc_gg_cache_mode();
        $max_bytes = lc_gg_get_max_cache_bytes();
        $expected_hash = $request['hash'] ?? '';

        $storage = 'none';
        $path = '';

        if ($bytes > $max_bytes) {
            $meta['store']['decision'] = 'metadata_only';
            $meta['store']['reason'] = 'oversize';
        } else {
            if ($mode === 'FILE') {
                $error = '';
                $path = LC_GG_Cache::write_file($cache_key, $body, $error);
                if ($path !== '') {
                    $storage = 'file';
                    $meta['store']['decision'] = 'stored';
                    $meta['store']['reason'] = null;
                } else {
                    $meta['store']['decision'] = 'metadata_only';
                    $meta['store']['reason'] = 'write_failed';
                    if (function_exists('gg_api_add_warning')) {
                        gg_api_add_warning($meta['endpoint_key'] ?? 'global', 'cache_write_failed', 'Cache write failed; storing metadata only.');
                    }
                }
            } elseif ($mode === 'KEEP') {
                $meta['store']['decision'] = 'metadata_only';
                $meta['store']['reason'] = 'reject_mode';
            } else {
                $meta['store']['decision'] = 'metadata_only';
                $meta['store']['reason'] = 'reject_mode';
            }
        }

        $meta['cache']['store'] = $storage;
        $meta['cache']['hit'] = false;
        $meta['cache']['ttl_seconds'] = $request['ttl'] ?? null;

        if ($expected_hash === '') {
            $meta['integrity']['state'] = 'disabled';
        } else {
            if ($meta['store']['decision'] === 'stored') {
                if (strtolower($sha256) === strtolower($expected_hash)) {
                    $meta['integrity']['state'] = 'verified';
                } else {
                    $meta['integrity']['state'] = 'mismatch';
                    $meta['error']['summary'] = 'Integrity mismatch.';
                    if (function_exists('gg_api_add_warning')) {
                        gg_api_add_warning($meta['endpoint_key'] ?? 'global', 'integrity_mismatch', 'Integrity mismatch detected.');
                    }
                    return array(
                        'ok' => false,
                        'error' => $meta['error']['summary'],
                        'meta' => $meta,
                    );
                }
            } else {
                $meta['integrity']['state'] = 'unknown';
                if (function_exists('gg_api_add_warning')) {
                    gg_api_add_warning($meta['endpoint_key'] ?? 'global', 'integrity_unknown', 'Integrity configured but cannot run without persisted bytes.');
                }
            }
        }

        if ($request['ttl'] > 0) {
            set_transient($cache_key, array(
                'storage' => $storage,
                'path' => $path,
                'meta' => $meta,
            ), $request['ttl']);
        }

        $decoded = $this->maybe_decode($body, $content_type);

        return array(
            'ok' => true,
            'data' => $decoded,
            'meta' => $meta,
        );
    }

    private function maybe_decode($body, $content_type) {
        $body = (string) $body;
        $content_type = strtolower((string) $content_type);
        $looks_json = strpos($content_type, 'json') !== false;

        if ($looks_json || preg_match('/^\s*[\[{]/', $body)) {
            $decoded = json_decode($body, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $body;
    }

    private function calculate_age($meta) {
        $fetched = $meta['fetch']['fetched_at_utc'] ?? '';
        if ($fetched === '') {
            return null;
        }
        $time = strtotime($fetched);
        if (!$time) {
            return null;
        }
        return max(0, time() - $time);
    }
}
