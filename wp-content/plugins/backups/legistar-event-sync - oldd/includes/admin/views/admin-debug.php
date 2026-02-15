<?php
/**
 * Admin Debug View
 *
 * @package Legistar_Sync
 * @var array $debug_data Debug data
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get TEC compatibility info
$tec_compat = new Legistar_Sync_TEC_Compatibility();
$compat_status = $tec_compat->get_compatibility_status();
$diagnostics = $tec_compat->get_diagnostics();
?>

<div class="wrap legistar-sync-debug">
    <h1>
        <span class="dashicons dashicons-admin-tools"></span>
        <?php esc_html_e( 'Debug & Repair Tools', 'legistar-sync' ); ?>
    </h1>

    <!-- TEC Compatibility Check -->
    <div class="legistar-card">
        <h2><?php esc_html_e( 'The Events Calendar Compatibility', 'legistar-sync' ); ?></h2>
        <table class="widefat legistar-compat-table">
            <tbody>
                <tr>
                    <th width="200"><?php esc_html_e( 'TEC Status', 'legistar-sync' ); ?></th>
                    <td>
                        <?php if ( ! empty($compat_status['is_active']) ) : ?>
                            <span class="legistar-status-badge success">✅ <?php esc_html_e( 'Active', 'legistar-sync' ); ?></span>
                        <?php else : ?>
                            <span class="legistar-status-badge error">❌ <?php esc_html_e( 'Not Active', 'legistar-sync' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php if ( ! empty($compat_status['version']) ) : ?>
                    <tr>
                        <th><?php esc_html_e( 'TEC Version', 'legistar-sync' ); ?></th>
                        <td>
                            <strong><?php echo esc_html( $compat_status['version'] ); ?></strong>
                            <?php if ( ! empty($compat_status['meets_minimum']) ) : ?>
                                <span class="legistar-status-badge success"><?php esc_html_e( 'Compatible', 'legistar-sync' ); ?></span>
                            <?php else : ?>
                                <span class="legistar-status-badge error">
                                    <?php 
                                    printf(
                                        esc_html__( 'Requires %s or higher', 'legistar-sync' ),
                                        esc_html( Legistar_Sync_TEC_Compatibility::MIN_TEC_VERSION )
                                    );
                                    ?>
                                </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ( ! empty($compat_status['errors']) && is_array($compat_status['errors']) ) : ?>
            <div class="notice notice-error inline">
                <h3><?php esc_html_e( 'Errors', 'legistar-sync' ); ?></h3>
                <ul>
                    <?php foreach ( $compat_status['errors'] as $error ) : ?>
                        <li><?php echo esc_html( $error ); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ( ! empty($compat_status['warnings']) && is_array($compat_status['warnings']) ) : ?>
            <div class="notice notice-warning inline">
                <h3><?php esc_html_e( 'Warnings', 'legistar-sync' ); ?></h3>
                <ul>
                    <?php foreach ( $compat_status['warnings'] as $warning ) : ?>
                        <li><?php echo esc_html( $warning ); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- TEC Features -->
        <h3><?php esc_html_e( 'Available Features', 'legistar-sync' ); ?></h3>
        <table class="widefat legistar-features-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Feature', 'legistar-sync' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'legistar-sync' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php
                $feature_labels = [
                    'post_type' => __( 'Events Post Type', 'legistar-sync' ),
                    'venue_post_type' => __( 'Venue Post Type', 'legistar-sync' ),
                    'organizer_post_type' => __( 'Organizer Post Type', 'legistar-sync' ),
                    'event_category_taxonomy' => __( 'Event Categories', 'legistar-sync' ),
                    'create_event_function' => __( 'Create Event Function', 'legistar-sync' ),
                    'update_event_function' => __( 'Update Event Function', 'legistar-sync' ),
                    'create_venue_function' => __( 'Create Venue Function', 'legistar-sync' ),
                    'custom_tables' => __( 'Custom Database Tables', 'legistar-sync' ),
                    'api_available' => __( 'TEC API', 'legistar-sync' ),
                    'timezone_support' => __( 'Timezone Support', 'legistar-sync' ),
                ];
                foreach ( $feature_labels as $key => $label ) : ?>
                    <tr>
                        <td><?php echo esc_html( $label ); ?></td>
                        <td>
                            <?php if ( ! empty($compat_status['features'][$key]) ) : ?>
                                <span class="legistar-status-badge success">✅ <?php esc_html_e( 'Available', 'legistar-sync' ); ?></span>
                            <?php else : ?>
                                <span class="legistar-status-badge error">❌ <?php esc_html_e( 'Not Available', 'legistar-sync' ); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="legistar-actions">
            <button type="button" class="button button-secondary" onclick="legistarRunCompatCheck()">🔧 <?php esc_html_e( 'Run Full Compatibility Check', 'legistar-sync' ); ?></button>
            <button type="button" class="button button-secondary" onclick="legistarRepairTEC()">🛠️ <?php esc_html_e( 'Attempt TEC Repair', 'legistar-sync' ); ?></button>
        </div>
        <div id="compat-results" class="hidden" role="status" aria-live="polite"></div>
    </div>

    <!-- Database Verification -->
    <div class="legistar-card">
        <h2><?php esc_html_e( 'Database Verification', 'legistar-sync' ); ?></h2>
        <?php $db_verify = $diagnostics['database_verification'] ?? []; ?>

        <?php if ( ! empty($db_verify['tables_exist']) && is_array($db_verify['tables_exist']) ) : ?>
            <h3><?php esc_html_e( 'Existing Tables', 'legistar-sync' ); ?></h3>
            <ul class="legistar-check-list">
                <?php foreach ( $db_verify['tables_exist'] as $table ) : 
                    $structure = $db_verify['table_structure'][$table] ?? []; ?>
                    <li>
                        <span class="dashicons dashicons-yes-alt success-icon"></span>
                        <code><?php echo esc_html( $table ); ?></code>
                        <?php if ( ! empty($structure) ) : ?>
                            <?php if ( $structure['status'] === 'complete' ) : ?>
                                <span class="legistar-status-badge success"><?php printf( esc_html__( '%d columns', 'legistar-sync' ), (int)$structure['columns'] ); ?></span>
                            <?php else : ?>
                                <span class="legistar-status-badge warning"><?php esc_html_e( 'Incomplete', 'legistar-sync' ); ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ( ! empty($db_verify['tables_missing']) && is_array($db_verify['tables_missing']) ) : ?>
            <h3><?php esc_html_e( 'Missing Tables', 'legistar-sync' ); ?></h3>
            <ul class="legistar-check-list">
                <?php foreach ( $db_verify['tables_missing'] as $table ) : ?>
                    <li>
                        <span class="dashicons dashicons-dismiss error-icon"></span>
                        <code><?php echo esc_html( $table ); ?></code>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <!-- Event Debugging -->
    <div class="legistar-card">
        <h2><?php esc_html_e( 'Event Debugging', 'legistar-sync' ); ?></h2>
        <div class="legistar-debug-form">
            <label for="debug-event-id"><?php esc_html_e( 'Enter Legistar Event ID:', 'legistar-sync' ); ?></label>
            <input type="text" id="debug-event-id" class="regular-text" placeholder="madison-12345" aria-describedby="debug-event-help">
            <button type="button" class="button button-secondary" onclick="legistarDebugEvent(document.getElementById('debug-event-id').value)">🔍 <?php esc_html_e( 'Debug Event', 'legistar-sync' ); ?></button>
            <p id="debug-event-help" class="description"><?php esc_html_e( 'Enter an event ID in the format: jurisdiction-number (e.g., madison-12345)', 'legistar-sync' ); ?></p>
        </div>
        <div id="debug-results" class="hidden" role="region" aria-live="polite"></div>
    </div>

    <!-- Event Repair Tools -->
    <div class="legistar-card">
        <h2><?php esc_html_e( 'Event Repair Tools', 'legistar-sync' ); ?></h2>
        <div class="legistar-repair-actions">
            <button type="button" class="button button-secondary" onclick="legistarRepairEvents()">🛠️ <?php esc_html_e( 'Repair All Legistar Events', 'legistar-sync' ); ?></button>
            <button type="button" class="button button-secondary" onclick="legistarRegenerateTEC()">🔄 <?php esc_html_e( 'Regenerate TEC Tables', 'legistar-sync' ); ?></button>
            <button type="button" class="button button-secondary" onclick="legistarVerifyEvents()">✓ <?php esc_html_e( 'Verify All Events', 'legistar-sync' ); ?></button>
        </div>
        <div id="repair-results" class="hidden" role="status" aria-live="polite"></div>
    </div>

    <!-- System Information -->
    <div class="legistar-card">
        
        <h2><?php esc_html_e( 'System Information', 'legistar-sync' ); ?></h2>
        <table class="widefat">
            <tbody>
$system_info = $debug_data['system_info'] ?? [];
                foreach ( $system_info as $key => $value ) {
                    // safe
        }                    <tr>
                        <th width="200"><?php echo esc_html( ucwords(str_replace('_',' ',$key)) ); ?></th>
                        <td>
                            <?php if ( is_bool($value) ) : ?>
                                <span class="legistar-status-badge <?php echo $value ? 'success' : 'error'; ?>">
                                    <?php echo $value ? '✅ ' . esc_html__('Enabled','legistar-sync') : '❌ ' . esc_html__('Disabled','legistar-sync'); ?>
                                </span>
                            <?php else : ?>
                                <?php echo esc_html( $value ); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
            </tbody>
        </table>
    </div>

    <!-- Debug Log -->
    <div class="legistar-card">
        <h2><?php esc_html_e( 'Debug Log', 'legistar-sync' ); ?></h2>
        <div class="legistar-debug-log-controls">
            <button type="button" class="button button-secondary" onclick="legistarRefreshLog()">🔄 <?php esc_html_e( 'Refresh Log', 'legistar-sync' ); ?></button>
            <button type="button" class="button button-secondary" onclick="legistarClearLog()">🗑️ <?php esc_html_e( 'Clear Log', 'legistar-sync' ); ?></button>
            <button type="button" class="button button-secondary" onclick="legistarExportLog()">📥 <?php esc_html_e( 'Export Log', 'legistar-sync' ); ?></button>
        </div>
        <?php if ( ! empty($debug_data['debug_log']) && is_array($debug_data['debug_log']) ) : ?>
            <pre class="legistar-log-content" id="debug-log-content"><?php echo esc_html( implode("\n", array_reverse($debug_data['debug_log'])) ); ?></pre>
        <?php else : ?>
            <p><?php esc_html_e( 'No debug entries yet. Enable WP_DEBUG to see logs.', 'legistar-sync' ); ?></p>
        <?php endif; ?>
    </div>

    <!-- Export Diagnostics -->
    <div class="legistar-card">
        <h2><?php esc_html_e( 'Export Diagnostics', 'legistar-sync' ); ?></h2>
        <button type="button" class="button button-primary" onclick="legistarExportDiagnostics()">📋 <?php esc_html_e('Export Full Diagnostics','legistar-sync');?></button>
        <div id="export-results" class="hidden" role="status" aria-live="polite"></div>
    </div>
</div>

<style>
/* Full styling: cards, tables, badges, lists, responsive */
.legistar-card{background:#fff;padding:20px;margin-bottom:25px;border-radius:6px;box-shadow:0 1px 4px rgba(0,0,0,0.08);}
.legistar-compat-table,.legistar-features-table,.legistar-card table{width:100%;border-collapse:collapse;margin-bottom:15px;}
.legistar-compat-table th,.legistar-compat-table td,.legistar-features-table th,.legistar-features-table td{padding:8px 12px;border-bottom:1px solid #e2e2e2;}
.legistar-features-table tbody tr:nth-child(odd){background:#f9f9f9;}
.legistar-status-badge{display:inline-block;padding:2px 8px;border-radius:12px;font-size:12px;font-weight:600;}
.legistar-status-badge.success{background:#46b450;color:#fff;}
.legistar-status-badge.error{background:#d63638;color:#fff;}
.legistar-status-badge.warning{background:#f5a623;color:#fff;}
.legistar-check-list{list-style:none;padding:0;}
.legistar-check-list li{display:flex;align-items:center;gap:10px;padding:6px 0;}
.success-icon{color:#46b450;}
.error-icon{color:#d63638;}
.legistar-actions,.legistar-repair-actions,.legistar-debug-log-controls{display:flex;gap:10px;flex-wrap:wrap;margin-top:15px;}
.legistar-actions button,.legistar-repair-actions button,.legistar-debug-log-controls button{white-space:nowrap;}
@media screen and (max-width:782px){.legistar-actions,.legistar-repair-actions,.legistar-debug-log-controls{flex-direction:column;}.legistar-actions button,.legistar-repair-actions button,.legistar-debug-log-controls button{width:100%;}}
</style>

<script>
function legistarRunCompatCheck(){
    const $results = jQuery('#compat-results');$results.html('<div class="notice notice-info"><p>Running compatibility check...</p></div>').removeClass('hidden');
    jQuery.post(ajaxurl,{action:'legistar_tec_compatibility',nonce:legistarSync.nonces.repair},function(response){
        if(response.success){
            const data = response.data.compatibility_status;let html='<div class="notice notice-success"><h4>Compatibility Check Results</h4>';
            html+='<p><strong>TEC Active:</strong> '+(data.is_active?'Yes':'No')+'</p>';
            if(data.version){html+='<p><strong>Version:</strong> '+data.version+'</p>';}
            if(Array.isArray(data.errors)&&data.errors.length>0){html+='<p><strong>Errors:</strong></p><ul>';data.errors.forEach(function(e){html+='<li>'+e+'</li>';});html+='</ul>';}
            if(Array.isArray(data.warnings)&&data.warnings.length>0){html+='<p><strong>Warnings:</strong></p><ul>';data.warnings.forEach(function(e){html+='<li>'+e+'</li>';});html+='</ul>';}
            html+='</div>'; $results.html(html);
        } else {$results.html('<div class="notice notice-error"><p>Check failed</p></div>');}
    });
}

function legistarRepairTEC(){if(!confirm('Attempt to repair TEC database issues?'))return;const $results=jQuery('#compat-results');$results.html('<div class="notice notice-info"><p>Attempting repair...</p></div>').removeClass('hidden');jQuery.post(ajaxurl,{action:'legistar_repair_tec',nonce:legistarSync.nonces.repair},function(response){if(response.success){let html='<div class="notice notice-success"><h4>Repair Results</h4>';if(Array.isArray(response.data.actions_taken)&&response.data.actions_taken.length>0){html+='<p><strong>Actions Taken:</strong></p><ul>';response.data.actions_taken.forEach(function(a){html+='<li>'+a+'</li>';});html+='</ul>';}html+='</div>';$results.html(html);}else{$results.html('<div class="notice notice-error"><p>Repair failed</p></div>');}});}

function legistarVerifyEvents(){const $results=jQuery('#repair-results');$results.html('<div class="notice notice-info"><p>Verifying events...</p></div>').removeClass('hidden');jQuery.post(ajaxurl,{action:'legistar_verify_events',nonce:legistarSync.nonces.repair},function(response){if(response.success){let html='<div class="notice notice-success"><h4>Verification Results</h4>';html+='<p><strong>Total Events:</strong> '+response.data.total+'</p>';html+='<p><strong>Valid:</strong> '+response.data.valid+'</p>';html+='<p><strong>Errors:</strong> '+response.data.errors+'</p>';html+='</div>';$results.html(html);}else{$results.html('<div class="notice notice-error"><p>Verification failed</p></div>');}});}

function legistarRepairEvents(){const $results=jQuery('#repair-results');$results.html('<div class="notice notice-info"><p>Repairing events...</p></div>').removeClass('hidden');jQuery.post(ajaxurl,{action:'legistar_repair_events',nonce:legistarSync.nonces.repair},function(response){if(response.success){let html='<div class="notice notice-success"><h4>Repair Complete</h4>';if(Array.isArray(response.data.repaired)&&response.data.repaired.length>0){html+='<ul>';response.data.repaired.forEach(function(e){html+='<li>'+e+'</li>';});html+='</ul>';}html+='</div>';$results.html(html);}else{$results.html('<div class="notice notice-error"><p>Repair failed</p></div>');}});}

function legistarRegenerateTEC(){if(!confirm('Regenerate TEC tables?'))return;const $results=jQuery('#repair-results');$results.html('<div class="notice notice-info"><p>Regenerating TEC tables...</p></div>').removeClass('hidden');jQuery.post(ajaxurl,{action:'legistar_regenerate_tec',nonce:legistarSync.nonces.repair},function(response){if(response.success){$results.html('<div class="notice notice-success"><p>TEC tables regenerated successfully</p></div>');}else{$results.html('<div class="notice notice-error"><p>Regeneration failed</p></div>');}});}

function legistarDebugEvent(eventId){if(!eventId)return alert('Enter an event ID');const $results=jQuery('#debug-results');$results.html('<div class="notice notice-info"><p>Debugging event...</p></div>').removeClass('hidden');jQuery.post(ajaxurl,{action:'legistar_debug_event',nonce:legistarSync.nonces.repair,event_id:eventId},function(response){if(response.success){$results.html('<pre>'+JSON.stringify(response.data,null,2)+'</pre>');}else{$results.html('<div class="notice notice-error"><p>Debug failed</p></div>');}});}

function legistarRefreshLog(){const $log=jQuery('#debug-log-content');if(!$log.length)return; jQuery.post(ajaxurl,{action:'legistar_refresh_log',nonce:legistarSync.nonces.repair},function(response){if(response.success){$log.text(response.data.join("\n"));}});}

function legistarClearLog(){if(!confirm('Clear debug log?'))return;const $log=jQuery('#debug-log-content');jQuery.post(ajaxurl,{action:'legistar_clear_log',nonce:legistarSync.nonces.repair},function(response){if(response.success){$log.text('');alert('Log cleared');}});}

function legistarExportLog(){jQuery.post(ajaxurl,{action:'legistar_export_log',nonce:legistarSync.nonces.repair},function(response){if(response.success){window.open(response.data.url,'_blank');}else{alert('Export failed');}});}

function legistarExportDiagnostics(){const $results=jQuery('#export-results');$results.html('<div class="notice notice-info"><p>Exporting diagnostics...</p></div>').removeClass('hidden');jQuery.post(ajaxurl,{action:'legistar_export_diagnostics',nonce:legistarSync.nonces.repair},function(response){if(response.success){$results.html('<div class="notice notice-success"><p>Diagnostics exported. <a href="'+response.data.url+'" target="_blank">Download</a></p></div>');}else{$results.html('<div class="notice notice-error"><p>Export failed</p></div>');}});}
</script>
