<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$module_id = (string) ( $context['module_id'] ?? wp_unique_id( 'ggd-datagov-' ) );
$heading = (string) ( $context['heading'] ?? 'Data.gov Dataset Freshness' );
$summary = (string) ( $context['summary'] ?? '' );
$caption = (string) ( $context['caption'] ?? 'Dataset freshness table from Data.gov records.' );
$table = is_array( $context['table'] ?? null ) ? $context['table'] : [];
$columns = is_array( $table['columns'] ?? null ) ? $table['columns'] : [];
$table_rows = is_array( $table['rows'] ?? null ) ? $table['rows'] : [];
$records_shown = isset( $context['records_shown'] ) ? (int) $context['records_shown'] : count( $table_rows );
$json_endpoint = (string) ( $context['json_endpoint'] ?? '' );
$data_note = (string) ( $context['data_note'] ?? '' );
$source_attribution = (string) ( $context['source_attribution'] ?? '' );
$last_updated = (string) ( $context['last_updated'] ?? 'Unknown' );
$error = (string) ( $context['error'] ?? '' );
?>
<section class="ggd-module ggd-module-datagov" role="region" aria-labelledby="<?php echo esc_attr( $module_id ); ?>">
    <h2 id="<?php echo esc_attr( $module_id ); ?>" class="ggd-module-title"><?php echo esc_html( $heading ); ?></h2>
    <?php if ( '' !== $summary ) : ?>
        <p class="ggd-summary"><?php echo esc_html( $summary ); ?></p>
    <?php endif; ?>
    <?php if ( '' !== $data_note ) : ?>
        <p class="ggd-summary"><?php echo esc_html( $data_note ); ?></p>
    <?php endif; ?>
    <div class="ggd-status-card" role="status" aria-live="polite">
        <h3 class="ggd-status-title">Data Status</h3>
        <p class="ggd-status-line">Records shown: <?php echo esc_html( (string) $records_shown ); ?></p>
        <p class="ggd-status-line">Last updated: <?php echo esc_html( '' !== $last_updated ? $last_updated : 'unknown' ); ?></p>
        <?php if ( $records_shown <= 0 && '' !== $json_endpoint ) : ?>
            <p class="ggd-status-empty">
                No records are shown right now. Check the JSON endpoint:
                <a href="<?php echo esc_url( $json_endpoint ); ?>">View JSON data</a>.
            </p>
        <?php endif; ?>
    </div>
    <?php if ( '' !== $error ) : ?>
        <p class="ggd-error" role="status"><?php echo esc_html( $error ); ?></p>
    <?php endif; ?>
    <table class="ggd-table">
        <caption><?php echo esc_html( $caption ); ?></caption>
        <thead>
            <tr>
                <?php foreach ( $columns as $column ) : ?>
                    <th scope="col"><?php echo esc_html( (string) ( $column['label'] ?? '' ) ); ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php if ( empty( $table_rows ) ) : ?>
                <tr>
                    <td colspan="<?php echo esc_attr( max( 1, count( $columns ) ) ); ?>">No dataset records found.</td>
                </tr>
            <?php else : ?>
                <?php foreach ( $table_rows as $row ) : ?>
                    <tr>
                        <?php foreach ( $columns as $column ) : ?>
                            <?php $key = (string) ( $column['key'] ?? '' ); ?>
                            <td><?php echo wp_kses_post( (string) ( $row[ $key ] ?? '' ) ); ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    <p class="ggd-meta">Last updated: <?php echo esc_html( $last_updated ); ?></p>
    <?php if ( '' !== $source_attribution ) : ?>
        <p class="ggd-source-attribution"><?php echo esc_html( $source_attribution ); ?></p>
    <?php endif; ?>
</section>
