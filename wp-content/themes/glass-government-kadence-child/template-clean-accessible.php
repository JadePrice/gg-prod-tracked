<?php
/**
 * Template Name: Clean Accessible Home
 * Description: Accessible, clean homepage for Glass Government
 */

// Prevent direct access
if (!defined('ABSPATH')) exit;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?php bloginfo('description'); ?>">
    <!-- Let WordPress handle the document title via wp_head(). Removing hard‑coded <title> improves SEO and accessibility. -->
    <?php wp_head(); ?>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #2B6CB0;
            --primary-dark: #215387;
            --text-dark: #1A202C;
            --text-medium: #4A5568;
            --text-light: #718096;
            --bg-light: #F7FAFC;
            --bg-pink: #ffeaea;
            --white: #ffffff;
        }

        /*
         * Accessibility helpers
         *
         * The .screen-reader-text class hides elements visually while
         * keeping them accessible to screen readers.  It is similar to
         * WordPress’s built‑in screen reader text but scoped to this
         * template.  The :focus-visible selector adds a visible outline
         * when navigating via keyboard without forcing outlines on mouse
         * interactions.
         */
        .screen-reader-text {
            position: absolute !important;
            width: 1px !important;
            height: 1px !important;
            padding: 0 !important;
            margin: -1px !important;
            overflow: hidden !important;
            clip: rect(0, 0, 0, 0) !important;
            white-space: nowrap !important;
            border: 0 !important;
        }

        *:focus-visible {
            outline: 2px solid var(--primary);
            outline-offset: 2px;
        }

        body {
            font-family: 'Geist Mono', monospace, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            line-height: 1.6;
            color: var(--text-medium);
            background: var(--bg-pink);
        }

        .skip-link {
            position: absolute;
            top: -40px;
            left: 0;
            background: var(--primary);
            color: white;
            padding: 8px;
            z-index: 100;
        }

        .skip-link:focus {
            top: 0;
        }

        header {
            background: var(--white);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 50;
        }

        .container {
            max-width: 1290px;
            margin: 0 auto;
            padding: 0 1.5rem;
        }

        .header-inner {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            gap: 2rem;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 1rem;
            text-decoration: none;
            color: var(--text-dark);
        }

        .logo img {
            width: 60px;
            height: 60px;
        }

        .site-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-dark);
        }

        .site-tagline {
            font-size: 0.875rem;
            color: var(--text-light);
        }

        nav ul {
            list-style: none;
            display: flex;
            gap: 1.5rem;
            flex-wrap: wrap;
        }

        nav a {
            color: var(--text-light);
            text-decoration: none;
            padding: 0.5rem 1rem;
            transition: color 0.3s;
        }

        nav a:hover,
        nav a:focus {
            color: var(--primary);
            outline: 2px solid var(--primary);
            outline-offset: 2px;
        }

        main {
            background: var(--bg-light);
            margin: 3rem auto;
            padding: 3rem 0;
        }

        .intro {
            text-align: center;
            font-size: 1.25rem;
            margin-bottom: 4rem;
            max-width: 800px;
            margin-left: auto;
            margin-right: auto;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin: 3rem 0;
        }

        .card {
            background: var(--white);
            padding: 2rem;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 12px rgba(0,0,0,0.1);
        }

        .card-icon {
            width: 80px;
            height: 80px;
            margin: 0 auto 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .card-icon svg {
            width: 100%;
            height: 100%;
        }

        .card h2 {
            font-size: 1.5rem;
            color: var(--text-dark);
            margin-bottom: 1rem;
            text-align: center;
        }

        .card a {
            color: var(--primary);
            font-weight: 600;
        }
        
        .card a.btn {
           color: var(--white); /* ensures buttons inside cards stay white */
        }

        .card a:hover {
            text-decoration: underline;
        }

        .card ul {
            list-style: none;
            margin-top: 1rem;
        }

        .card li {
            margin: 0.5rem 0;
            padding-left: 1.5rem;
            position: relative;
        }

        .card li::before {
            content: "→";
            position: absolute;
            left: 0;
            color: var(--primary);
        }

        .events-list {
            list-style: none;
        }

        .event-item {
            display: flex;
            gap: 1rem;
            padding: 1rem 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .event-date {
            flex-shrink: 0;
            text-align: center;
            background: var(--bg-light);
            padding: 0.5rem;
            border-radius: 0.25rem;
            min-width: 60px;
        }

        .event-month {
            font-size: 0.75rem;
            text-transform: uppercase;
            color: var(--text-light);
        }

        .event-day {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-dark);
        }

        .event-title {
            font-weight: 600;
            color: var(--text-dark);
        }

        .event-time {
            font-size: 0.875rem;
            color: var(--text-light);
        }

        footer {
            background: var(--white);
            padding: 2rem 0;
            text-align: center;
            color: var(--text-light);
        }

        .btn {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            background: var(--primary);
            color: var(--white) !important; /* forces white text */
            text-decoration: none;
            border-radius: 0.25rem;
            transition: background 0.3s;
            margin: 0.5rem;
        }

        .btn:hover,
        .btn:focus {
            background: var(--primary-dark);
            color: var(--white) !important; /* forces white text */
            outline: 2px solid var(--primary-dark);
            outline-offset: 2px;
        }

        @media (max-width: 768px) {
            .header-inner {
                flex-direction: column;
                align-items: flex-start;
            }

            nav ul {
                flex-direction: column;
                gap: 0.5rem;
            }

            .logo img {
                width: 50px;
                height: 50px;
            }

            .grid {
                grid-template-columns: 1fr;
            }
        }

        @media (prefers-contrast: high) {
            .card {
                border: 2px solid var(--text-dark);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            * {
                animation: none !important;
                transition: none !important;
            }
        }
    </style>
</head>
<body <?php body_class(); ?>>
    <?php wp_body_open(); ?>
    <a href="#main" class="skip-link">Skip to main content</a>

    <header role="banner">
        <div class="container">
            <div class="header-inner">
                <a href="<?php echo home_url(); ?>" class="logo">
                    <?php 
                    $logo = get_theme_mod('custom_logo');
                    if ($logo) {
                        echo wp_get_attachment_image($logo, 'full');
                    }
                    ?>
                    <div>
                        <div class="site-title"><?php bloginfo('name'); ?></div>
                        <div class="site-tagline"><?php bloginfo('description'); ?></div>
                    </div>
                </a>
                <nav role="navigation" aria-label="Main navigation">
                    <?php
                    wp_nav_menu(array(
                        'theme_location' => 'primary',
                        'container' => false,
                        'fallback_cb' => false
                    ));
                    ?>
                </nav>
            </div>
        </div>
    </header>

    <main id="main" role="main">
        <!-- Visually hidden H1 for accessibility.  Ensures each view has exactly one <h1> even when titles are turned off in the customizer. -->
        <h1 class="screen-reader-text"><?php the_title(); ?></h1>
        <div class="container">
            <?php if (have_posts()) : while (have_posts()) : the_post(); ?>
                <div class="intro">
                    <?php the_content(); ?>
                </div>
            <?php endwhile; endif; ?>

            <div class="grid">
                <article class="card">
                    <div class="card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                    </div>
                    <h2><a href="<?php echo home_url('/events/'); ?>">Madison & Dane County Calendar</a></h2>
                    <?php
                    // Get upcoming events using The Events Calendar
                    $events = tribe_get_events(array(
                        'posts_per_page' => 3,
                        'start_date' => 'now'
                    ));
                    if ($events) : ?>
                        <ul class="events-list">
                            <?php foreach ($events as $event) : ?>
                                <li class="event-item">
                                    <div class="event-date">
                                        <div class="event-month"><?php echo tribe_get_start_date($event, false, 'M'); ?></div>
                                        <div class="event-day"><?php echo tribe_get_start_date($event, false, 'j'); ?></div>
                                    </div>
                                    <div>
                                        <div class="event-title"><?php echo get_the_title($event); ?></div>
                                        <div class="event-time"><?php echo tribe_get_start_date($event, false, 'g:i A'); ?> - <?php echo tribe_get_end_date($event, false, 'g:i A'); ?></div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <a href="<?php echo home_url('/events/'); ?>" class="btn">View Full Calendar</a>
                </article>

                <article class="card">
                    <div class="card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"></circle>
                            <path d="M12 6v6l4 2"></path>
                        </svg>
                    </div>
                    <h2><a href="<?php echo home_url('/wp-content/uploads/2026/01/open-data.html'); ?>">Open Data Portal Catalog</a></h2>
                    <ul>
                        <li><a href="https://data-cityofmadison.opendata.arcgis.com">City of Madison Open Data</a></li>
                        <li><a href="https://madison.legistar.com/">Madison Meetings</a></li>
                        <li><a href="https://gis-countyofdane.opendata.arcgis.com/">Dane County Open Data</a></li>
                        <li><a href="https://dane.legistar.com">Dane County Meetings</a></li>
                    </ul>
                    <a href="<?php echo home_url('/wp-content/uploads/2026/01/open-data.html'); ?>" class="btn">View Full Catalog</a>
                </article>

                <article class="card">
                    <div class="card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="16" y1="13" x2="8" y2="13"></line>
                            <line x1="16" y1="17" x2="8" y2="17"></line>
                        </svg>
                    </div>
                    <h2><a href="<?php echo home_url('/civic-tools/'); ?>">Open Records Requests</a></h2>
                    <p>Glass Government provides resources and tools to help draft federal FOIA requests and Wisconsin State records requests.</p>
                    <a href="<?php echo home_url('/civic-tools/'); ?>" class="btn">Access Tools</a>
                </article>

                <article class="card">
                    <div class="card-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                        </svg>
                    </div>
                    <h2><a href="<?php echo home_url('/resources/'); ?>">Resources</a></h2>
                    <ul>
                        <li><a href="https://eff.org">Electronic Frontier Foundation</a></li>
                        <li><a href="http://Muckrock.com">Muckrock</a> - Request community</li>
                        <li><a href="http://Archive.org">Archive.org</a> - Web archive</li>
                        <li><a href="https://www.wisdoj.gov/Open%20Government/PRL_guide.pdf">WI Public Records Law Guide</a></li>
                    </ul>
                </article>
            </div>
        </div>
    </main>

    <footer role="contentinfo">
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> <?php bloginfo('name'); ?> | Creative Commons License</p>
            <p><?php bloginfo('description'); ?></p>
        </div>
    </footer>

    <?php wp_footer(); ?>
</body>
</html>