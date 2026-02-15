<?php
/**
 * Library Record Card Shared UI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class LC_Library_Card {

    public static function init() {
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'register_assets' ] );
    }

    public static function register_assets() {
        wp_register_style(
            'lc-library-card',
            LC_URL . 'assets/css/library-card.css',
            [],
            LC_VERSION
        );

        wp_register_script(
            'lc-library-card',
            LC_URL . 'assets/js/library-card.js',
            [],
            LC_VERSION,
            true
        );
    }

    public static function enqueue_assets() {
        wp_enqueue_style( 'lc-library-card' );
        wp_enqueue_script( 'lc-library-card' );
    }

    /**
     * Render Library Record Card HTML
     */
    public static function render( $data ) {
        self::enqueue_assets();
        
        $defaults = [
            'agency' => '',
            'title'  => 'RECORD',
            'source' => '',
            'when'   => '',
            'where'  => '',
            'hash'   => '',
            'url'    => '',
        ];
        $data = wp_parse_args( $data, $defaults );

        // Extract a short hash for IDs if full hash is present
        $short_hash = !empty($data['hash']) ? substr($data['hash'], 0, 8) : wp_rand(1000, 9999);

        ob_start();
        ?>
        <div class="lc-library-card" role="region" aria-labelledby="lc-card-title-<?php echo esc_attr( $short_hash ); ?>">
            <div id="lc-card-status" class="lc-sr-only" aria-live="polite"></div>
            
            <header class="lc-library-card-header">
                <p id="lc-card-title-<?php echo esc_attr( $short_hash ); ?>" class="lc-library-card-title">
                    <?php echo esc_html( $data['title'] ); ?>
                </p>
            </header>

            <?php if ( $data['agency'] ) : ?>
                <div class="lc-library-card-row">
                    <span class="lc-library-card-label">AGENCY:</span>
                    <span class="lc-library-card-value"><?php echo esc_html( $data['agency'] ); ?></span>
                </div>
            <?php endif; ?>

            <?php if ( $data['source'] ) : ?>
                <div class="lc-library-card-row">
                    <span class="lc-library-card-label">SOURCE:</span>
                    <span class="lc-library-card-value"><?php echo esc_html( $data['source'] ); ?></span>
                </div>
            <?php endif; ?>

            <?php if ( $data['when'] ) : ?>
                <div class="lc-library-card-row">
                    <span class="lc-library-card-label">WHEN:</span>
                    <span class="lc-library-card-value"><?php echo esc_html( $data['when'] ); ?></span>
                </div>
            <?php endif; ?>

            <?php if ( $data['where'] ) : ?>
                <div class="lc-library-card-row">
                    <span class="lc-library-card-label">WHERE:</span>
                    <span class="lc-library-card-value"><?php echo esc_html( $data['where'] ); ?></span>
                </div>
            <?php endif; ?>

            <div class="lc-library-card-hash-container">
                <span class="lc-library-card-hash-label">RECORD HASH:</span>
                <?php if ( $data['hash'] ) : ?>
                    <code class="lc-library-card-hash-value"><?php echo esc_html( $data['hash'] ); ?></code>
                    <button type="button" class="lc-copy-hash-btn" data-hash="<?php echo esc_attr( $data['hash'] ); ?>">
                        COPY
                    </button>
                <?php else : ?>
                    <span class="lc-library-card-hash-value">not available</span>
                <?php endif; ?>
            </div>

            <?php if ( $data['url'] ) : ?>
                <footer class="lc-library-card-footer">
                    <a href="<?php echo esc_url( $data['url'] ); ?>" class="lc-library-card-link" target="_blank" rel="noopener">
                        VIEW ORIGINAL &rarr;
                    </a>
                </footer>
            <?php endif; ?>
            
            <div class="lc-card-deco-line" aria-hidden="true"></div>
        </div>
        <?php
        return ob_get_clean();
    }
}
