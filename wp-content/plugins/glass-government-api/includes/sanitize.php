<?php
if (!defined('ABSPATH')) {
    exit;
}

// Prefer Core canonical implementations when available.
if (function_exists('lc_gg_env')) {
    if (!function_exists('gg_api_env')) {
        function gg_api_env(...$args) {
            return lc_gg_env(...$args);
        }
    }
    if (!function_exists('gg_api_upstream_enabled')) {
        function gg_api_upstream_enabled(...$args) {
            return lc_gg_upstream_enabled(...$args);
        }
    }
    if (!function_exists('gg_api_is_local_environment')) {
        function gg_api_is_local_environment(...$args) {
            return lc_gg_is_local_environment(...$args);
        }
    }
    if (!function_exists('gg_api_parse_allowlist')) {
        function gg_api_parse_allowlist(...$args) {
            return lc_gg_parse_allowlist(...$args);
        }
    }
    if (!function_exists('gg_api_default_settings')) {
        function gg_api_default_settings(...$args) {
            return lc_gg_default_settings(...$args);
        }
    }
    if (!function_exists('gg_api_get_settings')) {
        function gg_api_get_settings(...$args) {
            return lc_gg_get_settings(...$args);
        }
    }
    if (!function_exists('gg_api_allowed_sources')) {
        function gg_api_allowed_sources(...$args) {
            return lc_gg_allowed_sources(...$args);
        }
    }
    if (!function_exists('gg_api_allowed_displays')) {
        function gg_api_allowed_displays(...$args) {
            return lc_gg_allowed_displays(...$args);
        }
    }
    if (!function_exists('gg_api_normalize_base_url')) {
        function gg_api_normalize_base_url(...$args) {
            return lc_gg_normalize_base_url(...$args);
        }
    }
    if (!function_exists('gg_api_join_url')) {
        function gg_api_join_url(...$args) {
            return lc_gg_join_url(...$args);
        }
    }
    if (!function_exists('gg_api_sanitize_params')) {
        function gg_api_sanitize_params(...$args) {
            return lc_gg_sanitize_params(...$args);
        }
    }
    if (!function_exists('gg_api_params_to_query')) {
        function gg_api_params_to_query(...$args) {
            return lc_gg_params_to_query(...$args);
        }
    }
    if (!function_exists('gg_api_sanitize_hash')) {
        function gg_api_sanitize_hash(...$args) {
            return lc_gg_sanitize_hash(...$args);
        }
    }
    if (!function_exists('gg_api_cache_mode')) {
        function gg_api_cache_mode(...$args) {
            return lc_gg_cache_mode(...$args);
        }
    }
    if (!function_exists('gg_api_get_max_cache_bytes')) {
        function gg_api_get_max_cache_bytes(...$args) {
            return lc_gg_get_max_cache_bytes(...$args);
        }
    }
    if (!function_exists('gg_api_normalize_param_value')) {
        function gg_api_normalize_param_value(...$args) {
            return lc_gg_normalize_param_value(...$args);
        }
    }
    if (!function_exists('gg_api_is_tracking_param')) {
        function gg_api_is_tracking_param(...$args) {
            return lc_gg_is_tracking_param(...$args);
        }
    }
    if (!function_exists('gg_api_is_paging_param')) {
        function gg_api_is_paging_param(...$args) {
            return lc_gg_is_paging_param(...$args);
        }
    }
    if (!function_exists('gg_api_canonicalize_params')) {
        function gg_api_canonicalize_params(...$args) {
            return lc_gg_canonicalize_params(...$args);
        }
    }
    if (!function_exists('gg_api_endpoint_label')) {
        function gg_api_endpoint_label(...$args) {
            return lc_gg_endpoint_label(...$args);
        }
    }
    if (!function_exists('gg_api_adapter_allowed_hosts')) {
        function gg_api_adapter_allowed_hosts(...$args) {
            return lc_gg_adapter_allowed_hosts(...$args);
        }
    }
    if (!function_exists('gg_api_is_private_ip')) {
        function gg_api_is_private_ip(...$args) {
            return lc_gg_is_private_ip(...$args);
        }
    }
    if (!function_exists('gg_api_resolve_host_ips')) {
        function gg_api_resolve_host_ips(...$args) {
            return lc_gg_resolve_host_ips(...$args);
        }
    }
    if (!function_exists('gg_api_validate_absolute_url_for_adapter')) {
        function gg_api_validate_absolute_url_for_adapter(...$args) {
            return lc_gg_validate_absolute_url_for_adapter(...$args);
        }
    }
    if (!function_exists('gg_api_sanitize_endpoint')) {
        function gg_api_sanitize_endpoint(...$args) {
            return lc_gg_sanitize_endpoint(...$args);
        }
    }
    if (!function_exists('gg_api_sanitize_request')) {
        function gg_api_sanitize_request(...$args) {
            return lc_gg_sanitize_request(...$args);
        }
    }
    if (!function_exists('gg_api_generic_base_allowed')) {
        function gg_api_generic_base_allowed(...$args) {
            return lc_gg_generic_base_allowed(...$args);
        }
    }
    if (!function_exists('gg_api_log')) {
        function gg_api_log(...$args) {
            return lc_gg_log(...$args);
        }
    }
    if (!function_exists('gg_api_is_list')) {
        function gg_api_is_list(...$args) {
            return lc_gg_is_list(...$args);
        }
    }
    if (!function_exists('gg_api_csv_from_array')) {
        function gg_api_csv_from_array(...$args) {
            return lc_gg_csv_from_array(...$args);
        }
    }
} else {
    require_once __DIR__ . '/sanitize-legacy.php';
}
