<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Glass Government Core service utilities (moved from glass-government-api)
 * Canonical source for sanitize, settings, and policy helpers.
 */

function lc_gg_env($key) {
    if (defined($key)) {
        return constant($key);
    }
    $value = getenv($key);
    if ($value !== false) {
        return $value;
    }
    if (isset($_ENV[$key])) {
        return $_ENV[$key];
    }
    if (isset($_SERVER[$key])) {
        return $_SERVER[$key];
    }
    return null;
}

/**
 * Allow upstream adapters only when explicitly enabled AND non-production.
 * This enforces read-only WP in production.
 */
function lc_gg_upstream_enabled() {
    $flag = false;
    if (defined('GG_ENABLE_UPSTREAM_ADAPTERS')) {
        $flag = (GG_ENABLE_UPSTREAM_ADAPTERS === true || GG_ENABLE_UPSTREAM_ADAPTERS === '1' || GG_ENABLE_UPSTREAM_ADAPTERS === 1);
    } else {
        $env = lc_gg_env('GG_ENABLE_UPSTREAM_ADAPTERS');
        $flag = ($env === '1' || $env === 'true');
    }

    if (!$flag) {
        return false;
    }

    return lc_gg_is_non_production_environment();
}

function lc_gg_is_local_environment() {
    if (defined('GG_API_LOCAL_DEV') && GG_API_LOCAL_DEV) {
        return true;
    }
    if (function_exists('wp_get_environment_type')) {
        $env = wp_get_environment_type();
        if (in_array($env, array('local', 'development'), true)) {
            return true;
        }
    }
    if (defined('WP_ENV') && in_array(WP_ENV, array('local', 'development'), true)) {
        return true;
    }
    return false;
}

/**
 * Non-production environments (explicit only).
 * Used for upstream adapter gating.
 */
function lc_gg_is_non_production_environment() {
    if (defined('GG_API_LOCAL_DEV') && GG_API_LOCAL_DEV) {
        return true;
    }
    if (function_exists('wp_get_environment_type')) {
        $env = wp_get_environment_type();
        if (in_array($env, array('local', 'development', 'staging', 'test'), true)) {
            return true;
        }
        return false;
    }
    if (defined('WP_ENV')) {
        return in_array(WP_ENV, array('local', 'development', 'staging', 'test'), true);
    }
    return false;
}

function lc_gg_parse_allowlist($value) {
    if (is_array($value)) {
        $items = $value;
    } else {
        $value = (string) $value;
        $items = preg_split('/[\\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
    }
    $hosts = array();
    foreach ($items as $item) {
        $item = strtolower(trim((string) $item));
        if ($item !== '') {
            $hosts[] = $item;
        }
    }
    return array_values(array_unique($hosts));
}

function lc_gg_default_settings() {
    $generic_base = lc_gg_env('GG_API_GENERIC_BASE_URL');
    $generic_token = lc_gg_env('GG_API_GENERIC_BEARER_TOKEN');
    if ($generic_token === null || $generic_token === '') {
        $generic_token = lc_gg_env('GG_API_GENERIC_TOKEN');
    }
    $generic_allowlist = lc_gg_env('GG_API_GENERIC_ALLOWLIST');
    if ($generic_allowlist === null || $generic_allowlist === '') {
        $generic_allowlist = lc_gg_env('GG_API_ALLOWED_HOSTS');
    }
    $legistar_base = lc_gg_env('GG_API_LEGISTAR_BASE_URL');
    $legistar_client = lc_gg_env('GG_API_LEGISTAR_CLIENT_SLUG');
    $legistar_token = lc_gg_env('GG_API_LEGISTAR_TOKEN');
    $datagov_base = lc_gg_env('GG_API_DATAGOV_BASE_URL');
    $datagov_use_gsa = lc_gg_env('GG_API_DATAGOV_USE_GSA_WRAPPER');
    $datagov_gsa_base = lc_gg_env('GG_API_DATAGOV_GSA_BASE_URL');
    $datagov_api_key = lc_gg_env('GG_API_DATAGOV_API_KEY');
    $muckrock_base = lc_gg_env('GG_API_MUCKROCK_BASE_URL');
    $muckrock_token = lc_gg_env('GG_API_MUCKROCK_TOKEN');
    $default_refresh = lc_gg_env('GG_API_DEFAULT_REFRESH');
    $default_ttl = lc_gg_env('GG_API_DEFAULT_TTL');
    $max_cache_bytes = lc_gg_env('GG_API_MAX_CACHE_BYTES');

    return array(
        'generic_base_url' => lc_gg_normalize_base_url($generic_base ?? 'http://127.0.0.1:8008/'),
        'generic_allowlist' => $generic_allowlist ?? '',
        'default_refresh' => absint($default_refresh ?? 120),
        'default_ttl' => absint($default_ttl ?? 120),
        'max_cache_bytes' => absint($max_cache_bytes ?? 262144),
        'generic_bearer_token' => $generic_token ?? '',
        'legistar_base_url' => lc_gg_normalize_base_url($legistar_base ?? 'https://webapi.legistar.com/v1/'),
        'legistar_client_slug' => $legistar_client ?? '',
        'legistar_token' => $legistar_token ?? '',
        'datagov_base_url' => lc_gg_normalize_base_url($datagov_base ?? 'https://catalog.data.gov/api/3/'),
        'datagov_use_gsa_wrapper' => !empty($datagov_use_gsa) ? 1 : 0,
        'datagov_gsa_base_url' => lc_gg_normalize_base_url($datagov_gsa_base ?? 'https://api.gsa.gov/technology/datagov/v3/'),
        'datagov_api_key' => $datagov_api_key ?? '',
        'muckrock_base_url' => lc_gg_normalize_base_url($muckrock_base ?? 'https://www.muckrock.com/api_v2/'),
        'muckrock_token' => $muckrock_token ?? '',
    );
}

function lc_gg_get_settings() {
    // Preserve legacy settings key from glass-government-api.
    $saved = get_option('gg_api_settings', array());
    if (!is_array($saved)) {
        $saved = array();
    }
    return wp_parse_args($saved, lc_gg_default_settings());
}

function lc_gg_allowed_sources() {
    $sources = array('generic');
    if (lc_gg_upstream_enabled()) {
        $sources[] = 'legistar';
        $sources[] = 'datagov';
        $sources[] = 'muckrock';
    }
    return $sources;
}

function lc_gg_allowed_displays() {
    return array('json', 'table', 'csv');
}

function lc_gg_normalize_base_url($url) {
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    $url = esc_url_raw($url);
    if ($url === '') {
        return '';
    }
    return trailingslashit($url);
}

function lc_gg_join_url($base, $path) {
    $base = lc_gg_normalize_base_url($base);
    $path = ltrim((string) $path, '/');
    return $base . $path;
}

function lc_gg_sanitize_params($raw) {
    $params = array();
    if (is_array($raw)) {
        $params = $raw;
    } elseif (is_string($raw) && $raw !== '') {
        parse_str($raw, $params);
    }

    $clean = array();
    foreach ($params as $key => $value) {
        $clean_key = sanitize_key($key);
        if ($clean_key === '') {
            continue;
        }
        if (is_array($value)) {
            $value = implode(',', array_map('sanitize_text_field', $value));
        } else {
            $value = sanitize_text_field($value);
        }
        $clean[$clean_key] = $value;
    }
    return $clean;
}

function lc_gg_params_to_query($params) {
    if (!is_array($params) || empty($params)) {
        return '';
    }
    return http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function lc_gg_sanitize_hash($hash) {
    $hash = strtolower(trim((string) $hash));
    if ($hash === '') {
        return '';
    }
    if (!preg_match('/^[a-f0-9]{64}$/', $hash)) {
        return '';
    }
    return $hash;
}

function lc_gg_cache_mode() {
    if (defined('GG_API_CACHE_MODE')) {
        $mode = strtoupper((string) GG_API_CACHE_MODE);
    } else {
        $mode = 'FILE';
    }

    $allowed = array('FILE', 'KEEP', 'REJECT');
    if (!in_array($mode, $allowed, true)) {
        $mode = 'FILE';
        lc_gg_add_warning('global', 'invalid_cache_mode', 'Invalid GG_API_CACHE_MODE; defaulted to FILE.');
    }

    return $mode;
}

function lc_gg_get_max_cache_bytes() {
    if (defined('GG_API_MAX_CACHE_BYTES')) {
        $value = absint(GG_API_MAX_CACHE_BYTES);
        if ($value > 0) {
            return $value;
        }
    }

    $settings = lc_gg_get_settings();
    $value = absint($settings['max_cache_bytes'] ?? 0);
    if ($value > 0) {
        return $value;
    }

    return 262144;
}

/**
 * Bridge to admin warnings if available.
 */
function lc_gg_add_warning($endpoint_key, $warning_code, $message) {
    if (function_exists('gg_api_add_warning')) {
        gg_api_add_warning($endpoint_key, $warning_code, $message);
    } elseif (class_exists('LC_Logger')) {
        \LC_Logger::log('warning', (string) $message, [
            'endpoint' => $endpoint_key,
            'code' => $warning_code,
        ]);
    }
}

function lc_gg_normalize_param_value($value) {
    $value = is_string($value) ? trim($value) : $value;

    if (is_bool($value)) {
        return $value ? '1' : '0';
    }

    if (is_numeric($value)) {
        if (strpos((string) $value, '.') !== false) {
            return rtrim(rtrim((string) (float) $value, '0'), '.');
        }
        return (string) (int) $value;
    }

    $lower = strtolower((string) $value);
    if ($lower === 'true') {
        return '1';
    }
    if ($lower === 'false') {
        return '0';
    }

    return (string) $value;
}

function lc_gg_is_tracking_param($key) {
    if ($key === '_' || $key === 'cache_bust') {
        return true;
    }
    return strpos($key, 'utm_') === 0;
}

function lc_gg_is_paging_param($key) {
    $paging = array('page', 'page_size', 'per_page', 'limit', 'offset', 'start', 'rows');
    $sorting = array('sort', 'order', 'order_by', 'sort_by');
    return in_array($key, $paging, true) || in_array($key, $sorting, true);
}

function lc_gg_canonicalize_params($params, $mode) {
    $params = is_array($params) ? $params : array();

    $normalized = array();
    foreach ($params as $key => $value) {
        $clean_key = sanitize_key($key);
        if ($clean_key === '') {
            continue;
        }
        if (lc_gg_is_tracking_param($clean_key)) {
            continue;
        }
        if ($mode === 'endpoint' && lc_gg_is_paging_param($clean_key)) {
            continue;
        }
        if (is_array($value)) {
            $value = implode(',', array_map('lc_gg_normalize_param_value', $value));
        } else {
            $value = lc_gg_normalize_param_value($value);
        }
        $normalized[$clean_key] = $value;
    }

    ksort($normalized);
    return $normalized;
}

function lc_gg_endpoint_label($endpoint, $params) {
    $endpoint = ltrim((string) $endpoint, '/');
    $query = lc_gg_params_to_query($params);
    if ($query === '') {
        return $endpoint;
    }
    return $endpoint . '?' . $query;
}

function lc_gg_adapter_allowed_hosts($source, $settings) {
    $hosts = array();
    $add_host = function($url) use (&$hosts) {
        $url = lc_gg_normalize_base_url($url);
        if ($url === '') {
            return;
        }
        $parts = wp_parse_url($url);
        if (empty($parts['host'])) {
            return;
        }
        $hosts[] = strtolower($parts['host']);
    };

    switch ($source) {
        case 'legistar':
            $add_host($settings['legistar_base_url'] ?? '');
            break;
        case 'datagov':
            $add_host($settings['datagov_base_url'] ?? '');
            $add_host($settings['datagov_gsa_base_url'] ?? '');
            break;
        case 'muckrock':
            $add_host($settings['muckrock_base_url'] ?? '');
            break;
        case 'generic':
        default:
            $allowlist = lc_gg_parse_allowlist($settings['generic_allowlist'] ?? '');
            foreach ($allowlist as $host) {
                $hosts[] = strtolower($host);
            }
            $add_host($settings['generic_base_url'] ?? '');
            break;
    }

    return array_values(array_unique($hosts));
}

function lc_gg_is_private_ip($ip) {
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $long = ip2long($ip);
        if ($long === false) {
            return true;
        }
        $ranges = array(
            array('0.0.0.0', '0.255.255.255'),
            array('10.0.0.0', '10.255.255.255'),
            array('127.0.0.0', '127.255.255.255'),
            array('169.254.0.0', '169.254.255.255'),
            array('172.16.0.0', '172.31.255.255'),
            array('192.0.0.0', '192.0.0.255'),
            array('192.168.0.0', '192.168.255.255'),
            array('224.0.0.0', '239.255.255.255'),
        );
        foreach ($ranges as $range) {
            $min = ip2long($range[0]);
            $max = ip2long($range[1]);
            if ($long >= $min && $long <= $max) {
                return true;
            }
        }
        return false;
    }

    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $lower = strtolower($ip);
        if ($lower === '::1') {
            return true;
        }
        if (strpos($lower, 'fe80:') === 0) {
            return true;
        }
        if (strpos($lower, 'fc') === 0 || strpos($lower, 'fd') === 0) {
            return true;
        }
        return false;
    }

    return true;
}

function lc_gg_resolve_host_ips($host) {
    $ips = array();

    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips[] = $host;
        return $ips;
    }

    if (function_exists('dns_get_record')) {
        $records = dns_get_record($host, DNS_A + DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (!empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }
    }

    if (empty($ips)) {
        $ipv4s = gethostbynamel($host);
        if (is_array($ipv4s)) {
            $ips = array_merge($ips, $ipv4s);
        }
    }

    $ips = array_values(array_unique($ips));
    return $ips;
}

function lc_gg_validate_absolute_url_for_adapter($url, $source, $settings, &$error_reason) {
    $error_reason = '';
    $parts = wp_parse_url($url);
    if (empty($parts['scheme']) || empty($parts['host'])) {
        $error_reason = 'invalid_url';
        return false;
    }

    $scheme = strtolower($parts['scheme']);
    if ($scheme !== 'https' && !lc_gg_is_local_environment()) {
        $error_reason = 'invalid_url';
        return false;
    }

    $host = strtolower($parts['host']);
    if (filter_var($host, FILTER_VALIDATE_IP) && !lc_gg_is_local_environment()) {
        $error_reason = 'policy_denied';
        return false;
    }

    $allowed_hosts = lc_gg_adapter_allowed_hosts($source, $settings);
    if (!empty($allowed_hosts) && !in_array($host, $allowed_hosts, true)) {
        $error_reason = 'policy_denied';
        return false;
    }

    $ips = lc_gg_resolve_host_ips($host);
    if (empty($ips)) {
        $error_reason = 'invalid_url';
        return false;
    }

    foreach ($ips as $ip) {
        if (lc_gg_is_private_ip($ip) && !lc_gg_is_local_environment()) {
            $error_reason = 'policy_denied';
            return false;
        }
    }

    return true;
}

function lc_gg_sanitize_endpoint($endpoint, $allow_absolute, $source, $settings, $context, &$error_reason) {
    $error_reason = '';
    $endpoint = trim((string) $endpoint);
    if ($endpoint === '') {
        return '';
    }

    if (strpos($endpoint, '?') !== false) {
        $endpoint = strstr($endpoint, '?', true);
    }

    if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $endpoint)) {
        if (!$allow_absolute) {
            $error_reason = 'policy_denied';
            return '';
        }
        if (!lc_gg_validate_absolute_url_for_adapter($endpoint, $source, $settings, $error_reason)) {
            return '';
        }
        return $endpoint;
    }

    if (strpos($endpoint, '..') !== false || strpos($endpoint, '\\') !== false || strpos($endpoint, '//') !== false) {
        $error_reason = 'invalid_url';
        return '';
    }

    return ltrim($endpoint, '/');
}

function lc_gg_sanitize_request($request, $context, $trigger, &$error_reason) {
    $settings = lc_gg_get_settings();
    $error_reason = '';

    $source = sanitize_key($request['source'] ?? 'generic');
    if (!in_array($source, lc_gg_allowed_sources(), true)) {
        $error_reason = 'source_disabled';
        $source = 'generic';
    }

    $display = sanitize_key($request['display'] ?? 'json');
    if (!in_array($display, lc_gg_allowed_displays(), true)) {
        $display = 'json';
    }

    $allow_absolute = ($context === 'admin_test');
    $endpoint = lc_gg_sanitize_endpoint($request['endpoint'] ?? '', $allow_absolute, $source, $settings, $context, $error_reason);
    if ($endpoint === '' && $source === 'generic' && $error_reason === '') {
        $endpoint = 'health';
    }

    $refresh = absint($request['refresh'] ?? $settings['default_refresh']);
    if ($refresh <= 0) {
        $refresh = absint($settings['default_refresh']);
    }

    $ttl = absint($request['ttl'] ?? $settings['default_ttl']);
    if ($ttl <= 0) {
        $ttl = absint($settings['default_ttl']);
    }

    $params = lc_gg_sanitize_params($request['params'] ?? '');
    $params_query = lc_gg_params_to_query($params);

    $client = sanitize_text_field($request['client'] ?? '');
    $hash = lc_gg_sanitize_hash($request['hash'] ?? '');

    return array(
        'source' => $source,
        'display' => $display,
        'endpoint' => $endpoint,
        'refresh' => $refresh,
        'ttl' => $ttl,
        'params' => $params,
        'params_query' => $params_query,
        'headers' => array(),
        'client' => $client,
        'hash' => $hash,
        'trigger' => $trigger,
        'context' => $context,
    );
}

function lc_gg_generic_base_allowed($settings, $base_url, &$error_reason) {
    $error_reason = '';
    $base_url = lc_gg_normalize_base_url($base_url);
    if ($base_url === '') {
        $error_reason = 'Generic base URL is not configured.';
        return false;
    }

    $parts = wp_parse_url($base_url);
    if (empty($parts['scheme']) || empty($parts['host'])) {
        $error_reason = 'Invalid generic base URL.';
        return false;
    }

    $scheme = strtolower($parts['scheme']);
    if ($scheme !== 'https' && !lc_gg_is_local_environment()) {
        $error_reason = 'Generic base URL must be https.';
        return false;
    }

    $host = strtolower($parts['host']);
    if (filter_var($host, FILTER_VALIDATE_IP) && !lc_gg_is_local_environment()) {
        $error_reason = 'Generic base URL must not use a direct IP.';
        return false;
    }

    $allowlist = lc_gg_parse_allowlist($settings['generic_allowlist'] ?? '');
    if (empty($allowlist) && !lc_gg_is_local_environment()) {
        $error_reason = 'Generic base URL not allowlisted.';
        return false;
    }
    if (!empty($allowlist) && !in_array($host, $allowlist, true)) {
        $error_reason = 'Generic base URL not allowlisted.';
        return false;
    }

    $ips = lc_gg_resolve_host_ips($host);
    if (empty($ips)) {
        $error_reason = 'Generic base URL does not resolve.';
        return false;
    }
    foreach ($ips as $ip) {
        if (lc_gg_is_private_ip($ip) && !lc_gg_is_local_environment()) {
            $error_reason = 'Generic base URL resolves to a private IP.';
            return false;
        }
    }

    return true;
}

function lc_gg_log($message) {
    $uploads = wp_upload_dir();
    if (empty($uploads['basedir'])) {
        return;
    }
    $dir = trailingslashit($uploads['basedir']) . 'gg-api';
    wp_mkdir_p($dir);
    $line = '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . $message . PHP_EOL;
    $file = trailingslashit($dir) . 'cron.log';
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
}

function lc_gg_is_list($array) {
    if (!is_array($array)) {
        return false;
    }
    $keys = array_keys($array);
    return $keys === range(0, count($array) - 1);
}

function lc_gg_csv_from_array($data) {
    if (!is_array($data) || empty($data)) {
        return '';
    }

    $rows = array();
    if (lc_gg_is_list($data)) {
        foreach ($data as $row) {
            if (is_object($row)) {
                $row = (array) $row;
            }
            if (!is_array($row)) {
                $row = array('value' => $row);
            }
            $rows[] = $row;
        }
    } else {
        $rows[] = $data;
    }

    $headers = array();
    foreach ($rows as $row) {
        foreach ($row as $key => $value) {
            if (!in_array($key, $headers, true)) {
                $headers[] = $key;
            }
        }
    }

    $fh = fopen('php://temp', 'r+');
    if (!$fh) {
        return '';
    }

    fputcsv($fh, $headers);
    foreach ($rows as $row) {
        $line = array();
        foreach ($headers as $header) {
            $value = $row[$header] ?? '';
            if (is_array($value) || is_object($value)) {
                $value = wp_json_encode($value);
            }
            $line[] = $value;
        }
        fputcsv($fh, $line);
    }

    rewind($fh);
    $csv = stream_get_contents($fh);
    fclose($fh);

    return $csv;
}
