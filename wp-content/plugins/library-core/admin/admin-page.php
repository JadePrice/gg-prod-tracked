<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', 'library_core_admin_menu' );

function library_core_admin_menu() {
    add_menu_page(
        'Library Core',
        'Library Core',
        'manage_options',
        'library-core',
        'library_core_admin_page',
        'dashicons-book-alt',
        30
    );
}

function library_core_admin_page() {

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Insufficient permissions.' );
    }

    $total_items = function_exists('library_core_get_total_items') ? library_core_get_total_items() : 0;
    $recent_logs = function_exists('library_core_get_recent_logs') ? library_core_get_recent_logs(50) : [];
    $domains     = get_option( 'library_legistar_domains', [] );
    ?>

    <div class="wrap library-admin-wrap">
        <h1>Library Core</h1>

        <!-- Stats -->
        <div class="library-stats-section">
            <h2>Statistics</h2>
            <div class="library-stat-card">
                <div class="library-stat-number"><?php echo esc_html( number_format_i18n($total_items) ); ?></div>
                <div class="library-stat-label">Total Library Items</div>
            </div>
        </div>

        <!-- Legistar Domains -->
        <div class="library-legistar-section">
            <h2>Legistar Domains</h2>
            <p>Add one endpoint per line.</p>
            <form method="post">
                <?php wp_nonce_field( 'library_core_legistar_save' ); ?>
                <textarea name="library_legistar_domains" rows="6" style="width:100%;"><?php echo esc_textarea( implode("\n", $domains) ); ?></textarea>
                <p><button type="submit" class="button button-primary">Save Domains</button></p>
            </form>
        </div>

        <!-- Manual Ingestion -->
        <div class="library-ingestion-section">
            <h2>Manual Ingestion</h2>
            <form method="post">
                <?php wp_nonce_field( 'library_core_ingestion' ); ?>
                <button type="submit" name="library_trigger_ingestion" class="button button-primary">Run Ingestion Now</button>
            </form>
        </div>

        <!-- Logs -->
        <div class="library-log-section">
            <h2>Ingestion Log</h2>
            <?php if ( empty($recent_logs) ) : ?>
                <p class="library-log-empty">No events logged yet.</p>
            <?php else: ?>
                <table class="library-log-table">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Type</th>
                            <th>Message</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $recent_logs as $log ): ?>
                            <tr>
                                <td><?php echo esc_html($log['timestamp']); ?></td>
                                <td><?php echo esc_html( ucfirst($log['type']) ); ?></td>
                                <td><?php echo esc_html($log['message']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    </div>

<?php
}
