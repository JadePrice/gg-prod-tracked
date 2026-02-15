<?php
/**
 * Accessibility toggle widget — reduce transparency + high contrast buttons.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="gl-a11y-toggle" role="group" aria-label="<?php esc_attr_e( 'Accessibility preferences', 'glass-library' ); ?>" aria-describedby="gl-a11y-toggle-desc">
	<button
		type="button"
		class="gl-a11y-btn"
		data-pref="reduce-transparency"
		aria-pressed="false"
	>
		<?php esc_html_e( 'Reduce transparency', 'glass-library' ); ?>
	</button>
	<button
		type="button"
		class="gl-a11y-btn"
		data-pref="high-contrast"
		aria-pressed="false"
	>
		<?php esc_html_e( 'High contrast', 'glass-library' ); ?>
	</button>
	<span class="screen-reader-text" id="gl-a11y-toggle-desc">
		<?php esc_html_e( 'Toggle display preferences. Changes are saved and persist across pages.', 'glass-library' ); ?>
	</span>
</div>
