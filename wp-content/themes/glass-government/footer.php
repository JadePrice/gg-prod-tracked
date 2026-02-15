<?php
/**
 * Footer Template
 *
 * @package GlassGovernment
 * @since 2.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}
?>

</main><!-- #main-content -->

<footer class="site-footer" id="colophon" role="contentinfo">
    <div class="container">
        <div class="footer-grid">

            <!-- Site Info Section -->
            <div class="footer-section" role="region" aria-labelledby="footer-site-info">
                <h3 class="footer-section__title" id="footer-site-info"><?php bloginfo('name'); ?></h3>
                <p><?php bloginfo('description'); ?></p>
            </div>

            <!-- Footer Navigation -->
            <?php if (has_nav_menu('footer')): ?>
                <div class="footer-section" role="navigation" aria-labelledby="footer-quick-links">
                    <h3 class="footer-section__title" id="footer-quick-links"><?php esc_html_e('Quick Links', 'kadence-child-glass'); ?></h3>
                    <?php
                    wp_nav_menu([
                        'theme_location' => 'footer',
                        'menu_class'     => 'footer-section__list',
                        'container'      => false,
                        'depth'          => 1,
                        'fallback_cb'    => false,
                    ]);
                    ?>
                </div>
            <?php endif; ?>

            <!-- Contact Section -->
            <div class="footer-section" role="region" aria-labelledby="footer-contact">
                <h3 class="footer-section__title" id="footer-contact"><?php esc_html_e('Contact', 'kadence-child-glass'); ?></h3>
                <ul class="footer-section__list" role="list">
                    <li>
                        <a href="mailto:info@glassgovernment.org" class="footer-section__link">
                            info@glassgovernment.org
                        </a>
                    </li>
                    <li>
                       
                        </a>
                    </li>
                </ul>
            </div>

        </div><!-- .footer-grid -->

        <!-- Footer Bottom -->
        <div class="footer-bottom">
            <p>
                &copy; <?php echo esc_html(date('Y')); ?> <?php bloginfo('name'); ?>. 
                <?php esc_html_e('Creative Commons CC Non-commercial', 'kadence-child-glass'); ?>
            </p>
            <p>
                
            </p>
        </div>
    </div><!-- .container -->
</footer>

<?php wp_footer(); ?>
</body>
</html>
