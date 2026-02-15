<?php
/**
 * Library Core – Loader
 *
 * Deterministic, safe file loading with graceful degradation.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class LC_Loader {

    private static bool $initialized = false;

    /**
     * Files to load with priority and criticality.
     */
    private static array $files = [
        // Core infrastructure
        'class-lc-error.php'      => ['priority' => 10, 'critical' => false],
        'class-lc-version.php'    => ['priority' => 10, 'critical' => true],
        'class-lc-db.php'         => ['priority' => 5,  'critical' => true],
        'class-lc-utils.php'       => ['priority' => 20, 'critical' => false],
        'class-lc-schema.php'      => ['priority' => 20, 'critical' => false],
        'class-lc-gg-service.php'  => ['priority' => 22, 'critical' => false],
        'class-lc-gg-meta.php'     => ['priority' => 24, 'critical' => false],
        'class-lc-gg-cache.php'    => ['priority' => 24, 'critical' => false],
        'class-lc-gg-fetcher.php'  => ['priority' => 28, 'critical' => false],
        'class-lc_registry.php'    => ['priority' => 30, 'critical' => false],

        // Data layer
        'class-lc-event.php'      => ['priority' => 40, 'critical' => false],
        'class-lc-storage.php'    => ['priority' => 40, 'critical' => false],
        'class-lc-adapters.php'   => ['priority' => 42, 'critical' => false],
        'class-lc-jobs.php'       => ['priority' => 45, 'critical' => false],
        'class-lc-cpt.php'        => ['priority' => 50, 'critical' => false],
        'class-lc-ingestor.php'   => ['priority' => 60, 'critical' => false],
        'class-lc-normalizer.php' => ['priority' => 60, 'critical' => false],

        // API & Tasks
        'class-lc-rest.php'       => ['priority' => 70, 'critical' => false],
        'class-lc-gg-rest.php'    => ['priority' => 70, 'critical' => false],
        'class-lc-gg-cron.php'    => ['priority' => 70, 'critical' => false],
        'class-lc-cron.php'       => ['priority' => 70, 'critical' => false],

        // Admin & UI
        'class-lc-admin.php'      => ['priority' => 80, 'critical' => false],
        'class-lc-shortcode.php'  => ['priority' => 90, 'critical' => false],
        'class-lc-library-card.php' => ['priority' => 95, 'critical' => false],
    ];

    /**
     * Initialize loader.
     */
    public static function init(): void {
        if (self::$initialized) {
            return;
        }

        self::$initialized = true;

        self::load_stubs();
        self::load_files();
        self::finalize();
    }

    /**
     * Load stub definitions early.
     */
    private static function load_stubs(): void {
        $stub_file = LC_PATH . 'includes/class-lc-stubs.php';

        if (!LC_Security::safe_require($stub_file)) {
            error_log('[Library Core] Failed to load stub definitions');
        }
    }

    /**
     * Load all registered files safely.
     */
    private static function load_files(): void {
        $base = LC_PATH . 'includes/';

        uasort(self::$files, static function ($a, $b) {
            return $a['priority'] <=> $b['priority'];
        });

        foreach (self::$files as $file => $meta) {
            $path = $base . $file;

            $loaded = LC_Security::safe_require($path);

            if (!$loaded && !empty($meta['critical'])) {
                LC_Logger::log(
                    LC_LOG_CRITICAL,
                    "Critical file failed to load: {$file}",
                    [
                        'plugin_state'    => 'Limited functionality',
                        'action_required' => 'Check file permissions or file integrity',
                    ]
                );
            }
        }
    }

    /**
     * Finalize loading: create stubs and report status.
     */
    private static function finalize(): void {
        if (function_exists('lc_create_stubs')) {
            lc_create_stubs();
        }

        add_action('init', [self::class, 'status_report'], 9999);
    }

    /**
     * Plugin status report.
     */
    public static function status_report(): void {
        if (!class_exists('LC_Stub_Factory')) {
            return;
        }

        global $lc_plugin_state;

        $loaded   = count($lc_plugin_state['files'][LC_STATUS_LOADED] ?? []);
        $missing  = count($lc_plugin_state['files'][LC_STATUS_MISSING] ?? []);
        $errors   = count($lc_plugin_state['files'][LC_STATUS_ERROR] ?? []);
        $stubs    = count(LC_Stub_Factory::get_created_stubs());

        $load_time   = microtime(true) - ($lc_plugin_state['start_time'] ?? microtime(true));
        $memory_used = memory_get_usage(true) - ($lc_plugin_state['memory_start'] ?? 0);

        LC_Logger::log(
            'system',
            'Plugin initialization complete',
            [
                'performance' => [
                    'load_time_ms'   => round($load_time * 1000, 2),
                    'memory_used_kb' => round($memory_used / 1024, 2),
                    'peak_memory_kb' => round(memory_get_peak_usage(true) / 1024, 2),
                ],
                'files' => [
                    'loaded'  => $loaded,
                    'stubs'   => $stubs,
                    'missing' => $missing,
                    'errors'  => $errors,
                ],
                'status' => $stubs > 5 ? 'degraded' : 'healthy',
                'stub_classes' => LC_Stub_Factory::get_created_stubs(),
            ],
            LC_LOG_INFO
        );

        if ($stubs > 3 && is_admin() && current_user_can('manage_options')) {
            add_action('admin_notices', [self::class, 'admin_stub_warning']);
        }
    }

    /**
     * Admin warning for degraded mode.
     */
    public static function admin_stub_warning(): void {
        $stub_count = count(LC_Stub_Factory::get_created_stubs());
        ?>
        <div class="notice notice-warning">
            <h3>Library Core: Limited Functionality</h3>
            <p>
                The plugin is using <?php echo (int) $stub_count; ?> stub classes because
                required files could not be loaded.
            </p>
            <p>Core data operations may not function correctly.</p>
            <p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=library-core-status')); ?>" class="button button-primary">
                    View Status Details
                </a>
                <a href="<?php echo esc_url(admin_url('plugins.php')); ?>" class="button">
                    Manage Plugins
                </a>
            </p>
        </div>
        <?php
    }
}
