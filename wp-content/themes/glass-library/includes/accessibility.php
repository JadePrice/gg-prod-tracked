<?php
/**
 * Accessibility hooks: skip link, toggle widget, live region.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Skip link — first thing inside the page wrapper.
 */
add_action( 'kadence_before_wrapper', function () {
	echo '<a class="gl-skip-link" href="#primary">' . esc_html__( 'Skip to main content', 'glass-library' ) . '</a>';
}, 1 );

/**
 * Accessibility toggle widget — after the header.
 */
add_action( 'kadence_after_header', function () {
	if ( locate_template( 'template-parts/accessibility-toggle.php' ) ) {
		get_template_part( 'template-parts/accessibility-toggle' );
	}
} );

/**
 * ARIA live region — in the footer for toggle announcements.
 */
add_action( 'wp_footer', function () {
	echo '<div id="gl-a11y-status" class="screen-reader-text" role="status" aria-live="polite"></div>';
} );
