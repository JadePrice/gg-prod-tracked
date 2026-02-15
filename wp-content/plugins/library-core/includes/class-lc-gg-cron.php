<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Core GG cron refresh (canonical job logic).
 */
class LC_GG_Cron {
    /**
     * Refresh configured endpoints using adapters.
     *
     * @param object $adapters Object exposing build_url() and get_headers()
     */
    public static function refresh_endpoints($adapters): void {
        $endpoints = get_option('gg_api_endpoints', array());
        if (!is_array($endpoints)) {
            $endpoints = array();
        }

        if (empty($endpoints)) {
            lc_gg_log('Cron refresh skipped: no endpoints configured.');
            return;
        }

        if (!$adapters || !method_exists($adapters, 'build_url') || !method_exists($adapters, 'get_headers')) {
            lc_gg_log('Cron refresh skipped: adapters unavailable.');
            return;
        }

        $fetcher = new LC_GG_Fetcher();

        foreach ($endpoints as $index => $item) {
            $error_reason = '';
            $request = lc_gg_sanitize_request($item, 'cron', 'cron', $error_reason);
            if ($error_reason !== '') {
                lc_gg_log('Cron endpoint ' . $index . ' invalid: ' . $error_reason);
                continue;
            }

            $error = '';
            $url = $adapters->build_url(
                $request['source'],
                $request['endpoint'],
                $request['params'],
                $request,
                $error
            );

            if ($url === '') {
                lc_gg_log('Cron endpoint ' . $index . ' error: ' . $error);
                continue;
            }

            $headers = $adapters->get_headers($request['source'], $request);

            $result = $fetcher->fetch(
                $request,
                $url,
                $headers
            );

            LC_GG_Meta::record_observed_endpoint($request, $result['meta'] ?? array());

            if (!empty($result['ok'])) {
                lc_gg_log('Cron refreshed ' . $request['source'] . ' ' . $url);
            } else {
                $msg = $result['error'] ?? 'unknown error';
                lc_gg_log('Cron fetch failed for ' . $request['source'] . ' ' . $url . ': ' . $msg);
            }
        }
    }
}
