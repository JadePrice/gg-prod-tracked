<?php
/**
 * Admin Dashboard View
 *
 * @package Legistar_Sync
 * @var array $data Dashboard data
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>

<div class="wrap legistar-sync-dashboard">
    <h1>
        <span class="dashicons dashicons-calendar-alt"></span>
        <?php esc_html_e( 'Legistar Event Sync', 'legistar-sync' ); ?>
    </h1>
    
    <?php if ( ! $data['tec_active'] ) : ?>
        <div class="notice notice-error">
            <p>
                <strong><?php esc_html_e( '⚠️ Warning:', 'legistar-sync' ); ?></strong>
                <?php esc_html_e( 'The Events Calendar plugin is not active. Sync will not work.', 'legistar-sync' ); ?>
            </p>
        </div>
    <?php endif; ?>
    
    <!-- Status Card -->
    <div class="legistar-card">
        <h2><?php esc_html_e( 'Sync Status', 'legistar-sync' ); ?></h2>
        
        <table class="widefat legistar-status-table">
            <tbody>
                <tr>
                    <th width="200"><?php esc_html_e( 'TEC Active', 'legistar-sync' ); ?></th>
                    <td>
                        <?php if ( $data['tec_active'] ) : ?>
                            <span class="legistar-status-badge success">
                                ✅ <?php esc_html_e( 'Yes', 'legistar-sync' ); ?>
                            </span>
                        <?php else : ?>
                            <span class="legistar-status-badge error">
                                ❌ <?php esc_html_e( 'No', 'legistar-sync' ); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Last Sync', 'legistar-sync' ); ?></th>
                    <td>
                        <?php if ( $data['last_sync'] ) : ?>
                            <span class="last-sync-time">
                                <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $data['last_sync'] ) ); ?>
                            </span>
                            <span class="last-sync-ago">
                                (<?php echo esc_html( human_time_diff( $data['last_sync'] ) ); ?> 
                                <?php esc_html_e( 'ago', 'legistar-sync' ); ?>)
                            </span>
                        <?php else : ?>
                            <span class="never-synced">
                                <?php esc_html_e( 'Never', 'legistar-sync' ); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Total Events', 'legistar-sync' ); ?></th>
                    <td>
                        <strong><?php echo esc_html( number_format_i18n( $data['total_events'] ) ); ?></strong> 
                        <?php esc_html_e( 'total,', 'legistar-sync' ); ?>
                        <strong><?php echo esc_html( number_format_i18n( $data['legistar_events'] ) ); ?></strong> 
                        <?php esc_html_e( 'from Legistar', 'legistar-sync' ); ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Next Auto Sync', 'legistar-sync' ); ?></th>
                    <td>
                        <?php if ( $data['next_sync'] ) : ?>
                            <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $data['next_sync'] ) ); ?>
                            (<?php echo esc_html( human_time_diff( $data['next_sync'] ) ); ?>)
                        <?php else : ?>
                            <span class="legistar-status-badge warning">
                                <?php esc_html_e( 'Not scheduled', 'legistar-sync' ); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>
        
        <div class="legistar-actions">
            <form method="post" class="legistar-sync-form">
                <?php wp_nonce_field( 'legistar_sync_action' ); ?>
                <input type="hidden" name="legistar_sync" value="1">
                
                <button type="submit" 
                        class="button button-primary button-large" 
                        <?php disabled( ! $data['tec_active'] ); ?>
                        aria-label="<?php esc_attr_e( 'Run full sync of Madison and Dane County events', 'legistar-sync' ); ?>">
                    🚀 <?php esc_html_e( 'Run Full Sync Now', 'legistar-sync' ); ?>
                </button>
                
                <button type="button" 
                        class="button button-secondary" 
                        onclick="document.getElementById('debug-log').classList.toggle('hidden')"
                        aria-expanded="false"
                        aria-controls="debug-log">
                    📋 <?php esc_html_e( 'Toggle Debug Log', 'legistar-sync' ); ?>
                </button>
                
                <p class="description">
                    <?php esc_html_e( 'Syncs Madison and Dane County events. May take several minutes.', 'legistar-sync' ); ?>
                </p>
            </form>
        </div>
        
        <!-- Debug Log -->
        <div id="debug-log" class="legistar-debug-log hidden" role="region" aria-label="<?php esc_attr_e( 'Debug Log', 'legistar-sync' ); ?>">
            <h3><?php esc_html_e( 'Debug Log (Last 100 entries)', 'legistar-sync' ); ?></h3>
            <?php
            $logger = new Legistar_Sync_Logger();
            $debug_log = $logger->get_recent_logs( 100 );
            ?>
            <?php if ( ! empty( $debug_log ) ) : ?>
               <pre class="legistar-log-content">
            <?php 
            if ( ! empty( $debug_log ) && is_array( $debug_log ) ) {
                echo esc_html( implode( "\n", array_reverse( $debug_log ) ) );
            } elseif ( ! empty( $debug_log ) ) {
             // fallback if it's a single string
                echo esc_html( $debug_log );
            } else {
                echo esc_html( 'No debug log available.' );
            }
            ?>
            </pre>
<?php else : ?>
                <p><?php esc_html_e( 'No debug entries yet. Enable WP_DEBUG to see logs.', 'legistar-sync' ); ?></p>
            <?php endif; ?>
        </div>
        
        <!-- Quick Actions -->
        <div class="legistar-quick-actions">
            <h3><?php esc_html_e( 'Quick Actions', 'legistar-sync' ); ?></h3>
            <p>
                <button type="button" class="button button-secondary" onclick="legistarTestAPI('madison')">
                    <?php esc_html_e( 'Test Madison API', 'legistar-sync' ); ?>
                </button>
                <button type="button" class="button button-secondary" onclick="legistarTestAPI('dane')">
                    <?php esc_html_e( 'Test Dane API', 'legistar-sync' ); ?>
                </button>
                <button type="button" class="button button-secondary" onclick="legistarClearCache()">
                    <?php esc_html_e( 'Clear Cache & Logs', 'legistar-sync' ); ?>
                </button>
                <button type="button" class="button button-secondary" onclick="legistarValidateFormat()">
                    <?php esc_html_e( 'Validate Format', 'legistar-sync' ); ?>
                </button>
            </p>
            <div id="action-results" class="hidden" role="status" aria-live="polite"></div>
        </div>
    </div>
    
    <!-- Last Results -->
    <?php if ( ! empty( $data['last_results']['results'] ) ) : ?>
        <div class="legistar-card">
            <h2><?php esc_html_e( 'Last Sync Results', 'legistar-sync' ); ?></h2>
            
            <?php foreach ( [ 'madison', 'dane' ] as $jurisdiction ) : ?>
                <?php if ( isset( $data['last_results']['results'][ $jurisdiction ] ) ) : ?>
                    <?php $stats = $data['last_results']['results'][ $jurisdiction ]; ?>
                    
                    <h3><?php echo esc_html( ucfirst( $jurisdiction ) ); ?></h3>
                    
                    <?php if ( isset( $stats['total'] ) && $stats['total'] > 0 ) : ?>
                        <div class="legistar-progress-bar" role="progressbar" aria-label="<?php echo esc_attr( ucfirst( $jurisdiction ) . ' sync progress' ); ?>">
                            <?php
                            $total = $stats['total'];
                            $segments = [
                                'created' => [ 'percent' => ( $stats['created'] / $total ) * 100, 'color' => '#46b450', 'label' => __( 'Created', 'legistar-sync' ) ],
                                'updated' => [ 'percent' => ( $stats['updated'] / $total ) * 100, 'color' => '#2271b1', 'label' => __( 'Updated', 'legistar-sync' ) ],
                                'unchanged' => [ 'percent' => ( $stats['unchanged'] / $total ) * 100, 'color' => '#f0c33c', 'label' => __( 'Unchanged', 'legistar-sync' ) ],
                                'skipped' => [ 'percent' => ( $stats['skipped'] / $total ) * 100, 'color' => '#ffb900', 'label' => __( 'Skipped', 'legistar-sync' ) ],
                                'errors' => [ 'percent' => ( $stats['errors'] / $total ) * 100, 'color' => '#d63638', 'label' => __( 'Errors', 'legistar-sync' ) ],
                            ];
                            ?>
                            
                            <div class="legistar-progress-segments">
                                <?php foreach ( $segments as $key => $segment ) : ?>
                                    <?php if ( $stats[ $key ] > 0 ) : ?>
                                        <div class="legistar-progress-segment" 
                                             style="width: <?php echo esc_attr( $segment['percent'] ); ?>%; background-color: <?php echo esc_attr( $segment['color'] ); ?>;"
                                             title="<?php echo esc_attr( $segment['label'] . ': ' . $stats[ $key ] ); ?>">
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <table class="widefat legistar-results-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Action', 'legistar-sync' ); ?></th>
                                <th><?php esc_html_e( 'Count', 'legistar-sync' ); ?></th>
                                <th><?php esc_html_e( 'Percentage', 'legistar-sync' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( [ 'total', 'created', 'updated', 'unchanged', 'skipped', 'errors' ] as $key ) : ?>
                                <?php if ( isset( $stats[ $key ] ) && $stats[ $key ] > 0 ) : ?>
                                    <tr>
                                        <td><?php echo esc_html( ucfirst( str_replace( '_', ' ', $key ) ) ); ?></td>
                                        <td><?php echo esc_html( number_format_i18n( $stats[ $key ] ) ); ?></td>
                                        <td>
                                            <?php 
                                            $total = $stats['total'] ?? 1;
                                            echo esc_html( round( ( $stats[ $key ] / $total ) * 100, 1 ) . '%' ); 
                                            ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php endforeach; ?>
            
            <?php if ( isset( $data['last_results']['duration'] ) ) : ?>
                <p>
                    <strong><?php esc_html_e( 'Duration:', 'legistar-sync' ); ?></strong>
                    <?php echo esc_html( number_format_i18n( $data['last_results']['duration'], 2 ) ); ?>
                    <?php esc_html_e( 'seconds', 'legistar-sync' ); ?>
                </p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    
    <!-- System Info -->
    <div class="legistar-card">
        <h2><?php esc_html_e( 'System Information', 'legistar-sync' ); ?></h2>
        <table class="widefat">
            <tbody>
                <tr>
                    <th width="200"><?php esc_html_e( 'Plugin Version', 'legistar-sync' ); ?></th>
                    <td><?php echo esc_html( LEGISTAR_SYNC_VERSION ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'PHP Version', 'legistar-sync' ); ?></th>
                    <td><?php echo esc_html( phpversion() ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'WordPress Version', 'legistar-sync' ); ?></th>
                    <td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Memory Limit', 'legistar-sync' ); ?></th>
                    <td><?php echo esc_html( ini_get( 'memory_limit' ) ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Current Memory', 'legistar-sync' ); ?></th>
                    <td><?php echo esc_html( round( memory_get_usage( true ) / 1024 / 1024, 2 ) . 'MB' ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Max Execution Time', 'legistar-sync' ); ?></th>
                    <td><?php echo esc_html( ini_get( 'max_execution_time' ) . ' ' . __( 'seconds', 'legistar-sync' ) ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Debug Mode', 'legistar-sync' ); ?></th>
                    <td>
                        <?php if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) : ?>
                            <span class="legistar-status-badge success">
                                ✅ <?php esc_html_e( 'Enabled', 'legistar-sync' ); ?>
                            </span>
                        <?php else : ?>
                            <span class="legistar-status-badge">
                                ❌ <?php esc_html_e( 'Disabled', 'legistar-sync' ); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>