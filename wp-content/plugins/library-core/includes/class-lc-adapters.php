<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Core adapter registry.
 */
class LC_Adapters {
    private static array $adapters = [];

    public static function register(LC_Adapter $adapter): void {
        self::$adapters[$adapter->get_source_system()] = $adapter;
    }

    public static function get(string $source_system) {
        return self::$adapters[$source_system] ?? null;
    }

    public static function all(): array {
        return self::$adapters;
    }
}
