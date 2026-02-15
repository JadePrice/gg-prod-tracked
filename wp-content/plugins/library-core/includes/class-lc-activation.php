<?php
/**
 * Library Core – Activation
 *
 * Minimal stub to allow plugin activation.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class LC_Activation {

    /**
     * Run on plugin activation.
     * Sets up initial options, database stubs, or other required state.
     */
    public static function activate(): void {
        // Record activation timestamp
        update_option('lc_plugin_activated_at', current_time('mysql'));

        // Ensure essential transient/state exists
        if (!get_option('lc_core_state')) {
            update_option('lc_core_state', [
                'status'        => 'initialized',
                'start_time'    => microtime(true),
                'memory_start'  => memory_get_usage(true),
            ]);
        }

        // If there’s a schema class, attempt minimal table setup
        if (class_exists('LC_Schema')) {
            try {
                LC_Schema::initialize_tables();
            } catch (\Throwable $e) {
                error_log('[Library Core] Schema initialization failed: ' . $e->getMessage());
            }
        }

        // Optional: create basic stubs for loader safety
        if (function_exists('lc_create_stubs')) {
            lc_create_stubs();
        }

        // Log activation
        if (class_exists('LC_Logger')) {
            LC_Logger::log(
                'system',
                'Library Core activated',
                ['version' => LC_VERSION ?? '2.0.0', 'timestamp' => current_time('mysql')],
                LC_LOG_INFO
            );
        }
    }

    /**
     * Hook into deactivation to clean up if needed.
     */
    public static function deactivate(): void {
        // Could clear scheduled tasks, transients, or temp data here
        LC_Logger::log(
            'system',
            'Library Core deactivated',
            ['version' => LC_VERSION ?? '2.0.0', 'timestamp' => current_time('mysql')],
            LC_LOG_INFO
        );
    }
}

// Hook WordPress activation/deactivation
register_activation_hook(LC_PATH . 'library-core.php', [LC_Activation::class, 'activate']);
register_deactivation_hook(LC_PATH . 'library-core.php', [LC_Activation::class, 'deactivate']);
