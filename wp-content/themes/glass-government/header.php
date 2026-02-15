<?php
/**
 * Header Template
 *
 * @package GlassGovernment
 * @since 2.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="profile" href="https://gmpg.org/xfn/11">
    <?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<?php glass_skip_links(); ?>

<header class="site-header" id="masthead" role="banner">
    <div class="container">
        <div class="header-inner">

            <!-- Site Logo -->
            <a href="<?php echo esc_url(home_url('/')); ?>" class="site-logo" rel="home" aria-label="<?php echo esc_attr(get_bloginfo('name') . ' - ' . __('Home', 'kadence-child-glass')); ?>">
                <?php if (has_custom_logo()): ?>
                    <?php the_custom_logo(); ?>
                <?php else: ?>
                    <div class="site-logo__text">
                        <span class="site-title"><?php bloginfo('name'); ?></span>
                        <?php
                        $description = get_bloginfo('description', 'display');
                        if ($description || is_customize_preview()):
                        ?>
                            <span class="site-tagline"><?php echo esc_html($description); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </a>

            <!-- Primary Navigation -->
            <nav id="primary-navigation" class="primary-nav" role="navigation" aria-label="<?php esc_attr_e('Primary Navigation', 'kadence-child-glass'); ?>">
                <?php
                if (has_nav_menu('primary')) {
                    wp_nav_menu([
                        'theme_location' => 'primary',
                        'menu_class'     => 'primary-nav__list',
                        'container'      => false,
                        'walker'         => new Glass_Mega_Menu_Walker(),
                    ]);
                }
                ?>
            </nav>

            <!-- Mobile Menu Toggle -->
            <button class="mobile-menu-toggle" aria-expanded="false" aria-controls="mobile-navigation" aria-label="<?php esc_attr_e('Open mobile menu', 'kadence-child-glass'); ?>">
                <svg class="mobile-menu-toggle__icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
                <span class="mobile-menu-toggle__label"><?php esc_html_e('Menu', 'kadence-child-glass'); ?></span>
            </button>

        </div>
    </div>
</header>

<!-- Mobile Navigation -->
<nav id="mobile-navigation" class="mobile-nav" role="navigation" aria-label="<?php esc_attr_e('Mobile Navigation', 'kadence-child-glass'); ?>" hidden>
    <div class="mobile-nav__header">
        <span class="site-title"><?php bloginfo('name'); ?></span>
        <button class="mobile-nav__close" aria-label="<?php esc_attr_e('Close mobile menu', 'kadence-child-glass'); ?>">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
        </button>
    </div>
    <?php
    if (has_nav_menu('primary')) {
        wp_nav_menu([
            'theme_location' => 'primary',
            'menu_class'     => 'mobile-nav__list',
            'container'      => false,
        ]);
    }
    ?>
</nav>

<!-- Mobile Overlay -->
<div class="mobile-overlay" hidden></div>

<main id="main-content" class="site-main" role="main">
