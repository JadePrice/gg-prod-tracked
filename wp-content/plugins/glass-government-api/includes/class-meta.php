<?php
if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('LC_GG_Meta')) {
    class GG_API_Meta extends LC_GG_Meta {}
} else {
    require_once __DIR__ . '/class-meta-legacy.php';
}
