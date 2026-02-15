<?php
if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('LC_GG_Fetcher')) {
    class GG_API_Fetcher extends LC_GG_Fetcher {}
} else {
    require_once __DIR__ . '/class-fetcher-legacy.php';
}
