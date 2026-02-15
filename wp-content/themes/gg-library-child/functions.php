<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_enqueue_scripts', function () {
    $v = '0.5.3';
    wp_enqueue_style('gg-child-fonts', get_stylesheet_directory_uri() . '/assets/css/fonts.css', [], $v);
    wp_enqueue_style('gg-child-tokens', get_stylesheet_directory_uri() . '/assets/css/tokens.css', ['gg-child-fonts'], $v);
    wp_enqueue_style('gg-child-global', get_stylesheet_directory_uri() . '/assets/css/global.css', ['gg-child-tokens'], $v);
    wp_enqueue_style('gg-child-components', get_stylesheet_directory_uri() . '/assets/css/components.css', ['gg-child-global'], $v);
    wp_enqueue_script('gg-child-menu', get_stylesheet_directory_uri() . '/assets/js/menu.js', [], $v, true);
});

/*
 * gg-fullcalendar still enqueues a legacy "glass" stylesheet (ggfc-glass). This
 * child theme is archival-only, so we dequeue it and rely on our own calendar,
 * filter-bar, and modal styles in components.css.
 */
add_action('wp_enqueue_scripts', function () {
    if (is_admin()) {
        return;
    }

    wp_dequeue_style('ggfc-glass');
    wp_deregister_style('ggfc-glass');
}, 1000);

add_action('wp_print_styles', function () {
    if (is_admin()) {
        return;
    }

    wp_dequeue_style('ggfc-glass');
}, 1);

/*
 * Parent glass-library registers the "Reduce transparency" control using an
 * anonymous callback in accessibility.php. We remove that callback when this
 * child theme runs; JS/CSS fallbacks still remove/hide it if parent changes.
 */
add_action('after_setup_theme', function () {
    global $wp_filter;

    if (!isset($wp_filter['kadence_after_header']) || !($wp_filter['kadence_after_header'] instanceof WP_Hook)) {
        return;
    }

    foreach ($wp_filter['kadence_after_header']->callbacks as $priority => $callbacks) {
        foreach ($callbacks as $callback_data) {
            $callback = $callback_data['function'] ?? null;
            if (!$callback instanceof Closure) {
                continue;
            }

            try {
                $ref = new ReflectionFunction($callback);
            } catch (Throwable $e) {
                continue;
            }

            $file = wp_normalize_path((string) $ref->getFileName());
            if (strpos($file, '/themes/glass-library/includes/accessibility.php') === false) {
                continue;
            }

            $start_line = (int) $ref->getStartLine();
            if ($start_line < 16 || $start_line > 24) {
                continue;
            }

            remove_action('kadence_after_header', $callback, (int) $priority);
        }
    }
}, 100);

// Block pattern: hero + provenance + draft home shelf modules.
add_action('init', function () {
    if (!function_exists('register_block_pattern_category') || !function_exists('register_block_pattern')) {
        return;
    }

    register_block_pattern_category('gg', ['label' => __('Glass Government', 'gg')]);

    register_block_pattern('gg/hero-provenance', [
        'title' => __('GG Hero + Provenance', 'gg'),
        'description' => __('H1 with provenance and catalog shelf modules', 'gg'),
        'content' => <<<'HTML'
<section class="gg-hero-card" aria-label="Site introduction">
  <div class="gg-container">
    <h1>Public records you can verify.</h1>
    <p class="gg-sub">Data from official sources. Hashes exposed. Methods documented.</p>
    <div class="gg-cta-row" aria-label="Primary tasks">
      <a class="btn btn-primary" href="/dashboards">Explore dashboards</a>
      <a class="btn btn-secondary" href="/calendar">Browse calendar</a>
      <a class="btn btn-tertiary" href="/foia">Open records tools</a>
    </div>
  </div>
</section>
<section class="gg-trust-band" aria-labelledby="provenance-title">
  <div class="gg-container">
    <h2 id="provenance-title">Provenance</h2>
    <ul class="gg-badges" aria-label="Data sources">
      <li>Legistar</li><li>MuckRock</li><li>Data.gov</li>
    </ul>
    <p class="gg-hash"><span>Example SHA-256:</span> <code>bd2b1aaf...9f1d</code></p>
    <p class="gg-ingest">Last ingest: <time datetime="2026-02-11T15:00:00Z">2026-02-11 15:00 UTC</time></p>
  </div>
</section>
<section class="gg-home-shelf" aria-labelledby="gg-shelf-records">
  <div class="gg-container">
    <p class="gg-home-shelf__label">Shelf A</p>
    <h2 id="gg-shelf-records" class="gg-home-shelf__heading">Records shelf</h2>
    <div class="gg-home-shelf__grid" role="list">
      <article class="lc-library-card lc-card--ledger" role="listitem" aria-label="Records shelf card">
        <header class="lc-library-card-header">
          <h3 class="lc-library-card-title">Latest records</h3>
        </header>
        <div class="lc-library-card-row">
          <span class="lc-library-card-label">SOURCE:</span>
          <span class="lc-library-card-value">Dashboards</span>
        </div>
        <div class="lc-library-card-row">
          <span class="lc-library-card-label">NOTES:</span>
          <span class="lc-library-card-value">Review what changed this week, then open source files for proof.</span>
        </div>
        <div class="lc-library-card-hash-container">
          <span class="lc-library-card-hash-label">CATALOG META:</span>
          <code class="lc-library-card-hash-value">updated weekly | shelf A</code>
        </div>
        <footer class="lc-library-card-footer">
          <a class="lc-library-card-link" href="/dashboards">Open records shelf</a>
        </footer>
        <div class="lc-card-deco-line" aria-hidden="true"></div>
      </article>
    </div>
  </div>
</section>
<section class="gg-home-shelf" aria-labelledby="gg-shelf-calendar">
  <div class="gg-container">
    <p class="gg-home-shelf__label">Shelf B</p>
    <h2 id="gg-shelf-calendar" class="gg-home-shelf__heading">Calendar shelf</h2>
    <div class="gg-home-shelf__grid" role="list">
      <article class="lc-library-card lc-card--ledger" role="listitem" aria-label="Calendar shelf card">
        <header class="lc-library-card-header">
          <h3 class="lc-library-card-title">Upcoming public meetings</h3>
        </header>
        <div class="lc-library-card-row">
          <span class="lc-library-card-label">SOURCE:</span>
          <span class="lc-library-card-value">Full calendar</span>
        </div>
        <div class="lc-library-card-row">
          <span class="lc-library-card-label">NOTES:</span>
          <span class="lc-library-card-value">Check meeting times, then open event notes and source links.</span>
        </div>
        <div class="lc-library-card-hash-container">
          <span class="lc-library-card-hash-label">CATALOG META:</span>
          <code class="lc-library-card-hash-value">view month | shelf B</code>
        </div>
        <footer class="lc-library-card-footer">
          <a class="lc-library-card-link" href="/calendar">Open calendar shelf</a>
        </footer>
        <div class="lc-card-deco-line" aria-hidden="true"></div>
      </article>
    </div>
  </div>
</section>
<section class="gg-home-shelf" aria-labelledby="gg-shelf-tools">
  <div class="gg-container">
    <p class="gg-home-shelf__label">Shelf C</p>
    <h2 id="gg-shelf-tools" class="gg-home-shelf__heading">Tools shelf</h2>
    <div class="gg-home-shelf__grid" role="list">
      <article class="lc-library-card lc-card--index" role="listitem" aria-label="Tools shelf card">
        <header class="lc-library-card-header">
          <h3 class="lc-library-card-title">Open records tools</h3>
        </header>
        <div class="lc-library-card-row">
          <span class="lc-library-card-label">SOURCE:</span>
          <span class="lc-library-card-value">FOIA tools</span>
        </div>
        <div class="lc-library-card-row">
          <span class="lc-library-card-label">NOTES:</span>
          <span class="lc-library-card-value">Use guided tools to draft and track public records requests.</span>
        </div>
        <div class="lc-library-card-hash-container">
          <span class="lc-library-card-hash-label">CATALOG META:</span>
          <code class="lc-library-card-hash-value">status live | shelf C</code>
        </div>
        <footer class="lc-library-card-footer">
          <a class="lc-library-card-link" href="/foia">Open tools shelf</a>
        </footer>
        <div class="lc-card-deco-line" aria-hidden="true"></div>
      </article>
    </div>
  </div>
</section>
HTML,
    ]);
});

// Skip link + guaranteed #main target.
add_action('wp_body_open', function () {
    echo '<a class="gg-skip-link" href="#main">Skip to content</a>';
    // Provide a target even if parent theme main lacks id="main".
    echo '<span id="main" class="gg-main-anchor" aria-hidden="true"></span>';
}, 0);

// aria-current helper.
add_filter('nav_menu_link_attributes', function ($atts, $item) {
    if (in_array('current-menu-item', $item->classes ?? [], true)) {
        $atts['aria-current'] = 'page';
    }
    return $atts;
}, 10, 2);

// Add stable body classes so Reading Room styles and texture stay page-scoped.
add_filter('body_class', function ($classes) {
    $classes[] = 'gg-library-child';

    if (is_admin()) {
        return array_values(array_unique($classes));
    }

    $reading_room_slugs = ['reading-room', 'calendar', 'data-tools', 'gg-dashboard'];
    $reading_room_scope = false;

    if ((function_exists('is_front_page') && is_front_page()) || (function_exists('is_home') && is_home())) {
        $reading_room_scope = true;
    }

    if (!$reading_room_scope && function_exists('is_page') && is_page($reading_room_slugs)) {
        $reading_room_scope = true;
    }

    if (!$reading_room_scope) {
        $request_path = trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
        foreach ($reading_room_slugs as $slug) {
            if ($request_path === $slug || strpos($request_path, $slug . '/') === 0) {
                $reading_room_scope = true;
                break;
            }
        }
    }

    if (!$reading_room_scope) {
        foreach ($classes as $class_name) {
            foreach ($reading_room_slugs as $slug) {
                if (strpos((string) $class_name, $slug) !== false) {
                    $reading_room_scope = true;
                    break 2;
                }
            }
        }
    }

    if ($reading_room_scope) {
        $classes[] = 'gg-reading-room';

        $form_markers = ['wpforms', 'gform', 'wpcf7', 'formidable'];
        $has_form_context = false;
        foreach ($classes as $class_name) {
            foreach ($form_markers as $marker) {
                if (strpos((string) $class_name, $marker) !== false) {
                    $has_form_context = true;
                    break 2;
                }
            }
        }

        if (!$has_form_context) {
            $classes[] = 'has-reading-room-texture';
        }
    }

    return array_values(array_unique($classes));
});

/*
 * Apply archival list/table classes on one canonical records page without
 * touching plugin output contracts. Reading Room slug is preferred; the
 * gg-dashboard page is the live fallback when Reading Room is absent.
 */
add_filter('the_content', function ($content) {
    if (is_admin() || !class_exists('WP_HTML_Tag_Processor')) {
        return $content;
    }

    if (!function_exists('is_page') || !is_page(['reading-room', 'gg-dashboard'])) {
        return $content;
    }

    $add_class_to_tag = static function (string $html, string $tag_name, string $class_name): string {
        $processor = new WP_HTML_Tag_Processor($html);
        $updated = false;
        while ($processor->next_tag(['tag_name' => $tag_name])) {
            $processor->add_class($class_name);
            $updated = true;
        }
        return $updated ? $processor->get_updated_html() : $html;
    };

    $content = $add_class_to_tag((string) $content, 'ul', 'gg-record-list');
    $content = $add_class_to_tag((string) $content, 'ol', 'gg-record-list');
    $content = $add_class_to_tag((string) $content, 'table', 'gg-record-table');

    return $content;
}, 20);
