#!/usr/bin/env php
<?php
if ( php_sapi_name() !== 'cli' ) {
    fwrite( STDERR, "This script must be run from the command line.\n" );
    exit( 1 );
}

$root = getenv( 'WP_LOCAL_ROOT' );
if ( ! $root ) {
    $root = dirname( __DIR__, 4 );
}
$root = rtrim( $root, '/' );

$loader = $root . '/wp-load.php';
if ( ! file_exists( $loader ) ) {
    fwrite( STDERR, "wp-load.php not found at: {$loader}\n" );
    exit( 1 );
}

require_once $loader;

$plugin = WP_PLUGIN_DIR . '/glass-government-e2e/glass-government-e2e.php';
if ( file_exists( $plugin ) && ! function_exists( 'gg_e2e_render_dashboard' ) ) {
    require_once $plugin;
}

if ( ! class_exists( 'GG_E2E_Runner' ) ) {
    fwrite( STDERR, "GG_E2E_Runner not available.\n" );
    exit( 1 );
}

$summary = GG_E2E_Runner::run();
$report = GG_E2E_Runner::build_validation_report( $summary );

echo $report['report'] . "\n";

exit( $report['ok'] ? 0 : 1 );
