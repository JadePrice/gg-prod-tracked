<?php
global $lc_plugin_state;
$stubs = isset( $stubs ) ? $stubs : [];
?>

<div class="wrap">
    <h1>Library Core Status</h1>

    <!-- Status Notices -->
    <div style="display:flex; gap:1rem; flex-wrap:wrap;">
        <div class="notice notice-success" style="flex:1; padding:1rem;">
            <h3><span class="dashicons dashicons-yes"></span> Plugin Active</h3>
            <p>Version <?php echo esc_html( LC_VERSION ); ?></p>
            <p>Core infrastructure running</p>
        </div>

        <div class="notice <?php echo count( $lc_plugin_state['files']['loaded'] ) > 5 ? 'notice-success' : 'notice-warning'; ?>" style="flex:1; padding:1rem;">
            <h3><span class="dashicons dashicons-media-code"></span> Files Loaded</h3>
            <p><?php echo count( $lc_plugin_state['files']['loaded'] ); ?> of <?php echo count( $lc_plugin_state['files']['loaded'] ) + count( $lc_plugin_state['files']['missing'] ); ?> files</p>
        </div>

        <div class="notice <?php echo empty( $stubs ) ? 'notice-success' : 'notice-warning'; ?>" style="flex:1; padding:1rem;">
            <h3><span class="dashicons dashicons-editor-code"></span> Stub Classes</h3>
            <p><?php echo count( $stubs ); ?></p>
            <p>Limited functionality</p>
        </div>
    </div>

    <!-- Detailed Tables -->
    <h2>Detailed Status</h2>

    <h3>Loaded Files</h3>
    <?php if ( ! empty( $lc_plugin_state['files']['loaded'] ) ) : ?>
        <table class="wp-list-table widefat striped">
            <thead>
                <tr>
                    <th>Status</th>
                    <th>File</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $lc_plugin_state['files']['loaded'] as $file ) : ?>
                    <tr>
                        <td><span class="dashicons dashicons-yes" style="color:#46b450;"></span></td>
                        <td><?php echo esc_html( $file ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else : ?>
        <p><em>No files loaded successfully</em></p>
    <?php endif; ?>

    <h3>Stub Classes</h3>
    <?php if ( ! empty( $stubs ) ) : ?>
        <table class="wp-list-table widefat striped">
            <thead>
                <tr>
                    <th>Status</th>
                    <th>Stub Class</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $stubs as $stub ) : ?>
                    <tr>
                        <td><span class="dashicons dashicons-warning" style="color:#f0ad4e;"></span></td>
                        <td><?php echo esc_html( $stub ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else : ?>
        <p><em>No stub classes in use</em></p>
    <?php endif; ?>

    <h3>Missing/Error Files</h3>
    <?php if ( ! empty( $lc_plugin_state['files']['missing'] ) ) : ?>
        <table class="wp-list-table widefat striped">
            <thead>
                <tr>
                    <th>Status</th>
                    <th>File</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $lc_plugin_state['files']['missing'] as $file ) : ?>
                    <tr>
                        <td><span class="dashicons dashicons-no" style="color:#d63638;"></span></td>
                        <td><?php echo esc_html( $file ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else : ?>
        <p><em>No missing files</em></p>
    <?php endif; ?>

    <!-- Quick Actions -->
    <h2>Quick Actions</h2>
    <p>
        <a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>" class="button button-primary">
            Manage Plugins
        </a>
        <a href="<?php echo esc_url( admin_url( 'tools.php?page=site-health' ) ); ?>" class="button">
            Site Health
        </a>
        <button type="button" class="button" onclick="location.reload();">
            Refresh Status
        </button>
    </p>
</div>


<style>
/* Grid layout for status cards */
.lc-status-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin: 20px 0;
}

/* Card styling */
.lc-status-card {
    background: #fff;
    border: 1px solid #ccd0d4;
    border-radius: 4px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 1px 1px rgba(0,0,0,0.04);
    transition: transform 0.15s ease;
}

.lc-status-card:hover {
    transform: translateY(-2px);
}

/* Status borders */
.lc-status-card.lc-status-healthy {
    border-left: 4px solid #46b450; /* green */
}
.lc-status-card.lc-status-warning {
    border-left: 4px solid #f0ad4e; /* yellow */
}
.lc-status-card.lc-status-error {
    border-left: 4px solid #d63638; /* red */
}

/* Headings inside cards */
.lc-status-card h3 {
    margin-top: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    font-size: 1.2em;
    font-weight: 600;
}

/* Big stats number */
.lc-stat {
    font-size: 2em;
    font-weight: bold;
    margin: 10px 0;
    color: #2271b1; /* WordPress blue */
}

/* Description text */
.lc-desc {
    color: #646970;
    margin: 0;
    font-size: 0.95em;
}

/* Quick actions buttons spacing */
.wrap .button {
    margin-right: 10px;
    margin-bottom: 5px;
}

/* Tables for detailed info */
.wp-list-table td,
.wp-list-table th {
    vertical-align: middle;
}

@media (max-width: 600px) {
    .lc-status-grid {
        grid-template-columns: 1fr;
    }
}
</style>
