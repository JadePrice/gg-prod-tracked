<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Core GG meta utilities (canonical).
 */

class LC_GG_Meta {
    public static function source_label($source) {
        switch ($source) {
            case 'legistar':
                return 'Legistar';
            case 'datagov':
                return 'Data.gov';
            case 'muckrock':
                return 'MuckRock';
            case 'generic':
            default:
                return 'Generic';
        }
    }

    public static function build_base($request, $url) {
        $endpoint_params = lc_gg_canonicalize_params($request['params'] ?? array(), 'endpoint');
        $cache_params = lc_gg_canonicalize_params($request['params'] ?? array(), 'cache');
        $endpoint_label = lc_gg_endpoint_label($request['endpoint'] ?? '', $endpoint_params);

        $endpoint_key = self::hash_key($request['source'], $request['endpoint'], $endpoint_params);
        $cache_key = self::hash_key($request['source'], $request['endpoint'], $cache_params);

        $meta = array(
            'meta_version' => 1,
            'source' => array(
                'adapter' => $request['source'],
                'label' => self::source_label($request['source']),
                'endpoint_label' => $endpoint_label,
            ),
            'fetch' => array(
                'fetched_at_utc' => null,
                'duration_ms' => null,
                'trigger' => $request['trigger'] ?? 'render',
            ),
            'endpoint_key' => $endpoint_key,
            'cache_key' => $cache_key,
            'http_status' => null,
            'content_type' => null,
            'bytes' => null,
            'store' => array(
                'decision' => 'none',
                'reason' => null,
            ),
            'cache' => array(
                'hit' => false,
                'age_seconds' => null,
                'ttl_seconds' => $request['ttl'] ?? null,
                'store' => 'none',
                'key' => null,
            ),
            'integrity' => array(
                'state' => ($request['hash'] ?? '') === '' ? 'disabled' : 'unknown',
                'sha256' => null,
                'sha256_truncated' => null,
            ),
            'error' => array(
                'summary' => null,
                'detail' => null,
            ),
        );

        return $meta;
    }

    public static function set_fetch_timing(&$meta, $start) {
        $meta['fetch']['fetched_at_utc'] = gmdate('c');
        $meta['fetch']['duration_ms'] = (int) round((microtime(true) - $start) * 1000);
    }

    public static function hash_key($source, $endpoint, $params) {
        $params_string = '';
        if (is_array($params) && !empty($params)) {
            $params_string = wp_json_encode($params);
        }
        return md5($source . '|' . $endpoint . '|' . $params_string);
    }

    public static function truncate_sha($sha) {
        $sha = (string) $sha;
        if (strlen($sha) <= 16) {
            return $sha;
        }
        return substr($sha, 0, 8) . '...' . substr($sha, -8);
    }

    public static function sanitize_error_summary($message) {
        $message = wp_strip_all_tags((string) $message);
        $message = preg_replace('/\s+/', ' ', $message);
        $message = trim($message);
        if (strlen($message) > 256) {
            $message = substr($message, 0, 256);
        }
        return $message;
    }

    public static function record_observed_endpoint($request, $meta) {
        $cap = defined('GG_API_OBSERVED_CAP') ? absint(GG_API_OBSERVED_CAP) : 50;
        if ($cap <= 0) {
            $cap = 50;
        }

        $key = $meta['endpoint_key'] ?? '';
        if ($key === '') {
            return;
        }

        $list = get_option('gg_api_observed_endpoints', array());
        if (!is_array($list)) {
            $list = array();
        }

        $error_state = !empty($meta['error']['summary']) || (($meta['integrity']['state'] ?? '') === 'mismatch');
        $entry = array(
            'endpoint_key' => $key,
            'source' => $request['source'] ?? '',
            'endpoint' => $request['endpoint'] ?? '',
            'params' => $request['params'] ?? array(),
            'endpoint_label' => $meta['source']['endpoint_label'] ?? '',
            'last_meta' => $meta,
            'last_seen' => time(),
            'has_error' => $error_state,
        );

        $list[$key] = $entry;

        if (count($list) > $cap) {
            uasort($list, function($a, $b) {
                $a_error = !empty($a['has_error']);
                $b_error = !empty($b['has_error']);
                if ($a_error !== $b_error) {
                    return $a_error ? -1 : 1;
                }
                return ($a['last_seen'] ?? 0) <=> ($b['last_seen'] ?? 0);
            });

            while (count($list) > $cap) {
                $last_key = array_key_last($list);
                if ($last_key === null) {
                    break;
                }
                unset($list[$last_key]);
            }
        }

        update_option('gg_api_observed_endpoints', $list, false);
    }
}
