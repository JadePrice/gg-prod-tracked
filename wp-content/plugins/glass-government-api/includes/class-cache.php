<?php
if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('LC_GG_Cache')) {
    class GG_API_Cache extends LC_GG_Cache {}
} else {
    require_once __DIR__ . '/class-cache-legacy.php';
}
