<?php
/**
 * Database setup and migrations for Library Core
 * Canonical storage layer
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'LC_DB' ) ) {

class LC_DB {

    /**
     * Table schemas
     * MUST be public: accessed by diagnostics + admin actions
     */
    public static array $table_schemas = [

        'events' => "
            CREATE TABLE `%sevents` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `event_uuid` char(36) NOT NULL UNIQUE,
                `event_id` varchar(255) NOT NULL,
                `title` text NOT NULL,
                `datetime` datetime NOT NULL,
                `location` text NOT NULL,
                `jurisdiction` varchar(100) NOT NULL,
                `source_url` text NOT NULL,
                `date_original` date,
                `time_original` time,
                `virtual_links` json,
                `virtual` tinyint(1) DEFAULT 0,
                `hybrid` tinyint(1) DEFAULT 0,
                `canceled` tinyint(1) DEFAULT 0,
                `agenda_url` text,
                `accessible_agenda_url` text,
                `minutes_url` text,
                `video_url` text,
                `ical_url` text,
                `details_url` text,
                `scraped_year` year NOT NULL,
                `timezone` varchar(50) NOT NULL DEFAULT 'UTC',
                `timezone_offset` varchar(10),
                `version` int unsigned NOT NULL DEFAULT 1,
                `first_seen` datetime NOT NULL,
                `last_updated` datetime NOT NULL,
                `body_id` int unsigned,
                `event_guid` varchar(255),
                `last_modified` datetime,
                `source_system` varchar(50) NOT NULL,
                `event_type` varchar(50) NOT NULL,
                `normalized_data` json NOT NULL,
                `raw_data` longblob,
                `raw_format` varchar(20),
                `ingestion_date` datetime NOT NULL,
                `last_checked` datetime,
                `next_check` datetime,
                `status` varchar(20) DEFAULT 'active',
                INDEX `idx_event_id` (`event_id`),
                INDEX `idx_datetime` (`datetime`),
                INDEX `idx_jurisdiction_type` (`jurisdiction`,`event_type`),
                INDEX `idx_source_system` (`source_system`),
                INDEX `idx_scraped_year` (`scraped_year`),
                INDEX `idx_canceled` (`canceled`),
                UNIQUE KEY `uq_source_event` (`source_system`,`event_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",

        'event_versions' => "
            CREATE TABLE `%sevent_versions` (
                `version_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `event_id` bigint(20) unsigned NOT NULL,
                `version` int unsigned NOT NULL,
                `normalized_data` json NOT NULL,
                `change_summary` text,
                `created_at` datetime NOT NULL,
                INDEX `idx_event_version` (`event_id`,`version`),
                FOREIGN KEY (`event_id`) REFERENCES `%sevents`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",

        'event_search' => "
            CREATE TABLE `%sevent_search` (
                `event_id` bigint(20) unsigned NOT NULL PRIMARY KEY,
                `title` text NOT NULL,
                `content` longtext,
                `metadata` text,
                FULLTEXT INDEX `idx_fulltext` (`title`,`content`,`metadata`),
                FOREIGN KEY (`event_id`) REFERENCES `%sevents`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",

        'event_relationships' => "
            CREATE TABLE `%sevent_relationships` (
                `relationship_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `source_event_id` bigint(20) unsigned NOT NULL,
                `target_event_id` bigint(20) unsigned NOT NULL,
                `relationship_type` varchar(50) NOT NULL,
                `confidence` decimal(3,2) DEFAULT 1.00,
                `created_at` datetime NOT NULL,
                `updated_at` datetime,
                INDEX `idx_source` (`source_event_id`,`relationship_type`),
                INDEX `idx_target` (`target_event_id`,`relationship_type`),
                UNIQUE KEY `uq_relationship` (`source_event_id`,`target_event_id`,`relationship_type`),
                FOREIGN KEY (`source_event_id`) REFERENCES `%sevents`(`id`) ON DELETE CASCADE,
                FOREIGN KEY (`target_event_id`) REFERENCES `%sevents`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",

        'ingestion_queue' => "
            CREATE TABLE `%singestion_queue` (
                `queue_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `source_system` varchar(50) NOT NULL,
                `operation` varchar(50) NOT NULL,
                `parameters` json NOT NULL,
                `status` varchar(20) DEFAULT 'pending',
                `priority` tinyint DEFAULT 5,
                `attempts` tinyint DEFAULT 0,
                `last_attempt` datetime,
                `next_attempt` datetime,
                `result` json,
                `created_at` datetime NOT NULL,
                INDEX `idx_status_priority` (`status`,`priority`),
                INDEX `idx_next_attempt` (`next_attempt`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",
    ];

    /**
     * Create tables safely
     */
    public static function create_tables(): array {
        global $wpdb;
        $results = [];

        if ( ! $wpdb instanceof wpdb ) {
            return ['error' => 'Database unavailable'];
        }

        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $prefix = $wpdb->prefix . 'lc_';

        foreach ( self::$table_schemas as $name => $schema ) {
            try {
                $sql = sprintf( $schema, $prefix, $prefix, $prefix );
                $res = dbDelta( $sql );
                $results[ $name ] = ! empty( $res );
            } catch ( Throwable $e ) {
                $results[ $name ] = 'Error: ' . $e->getMessage();
            }
        }

        return $results;
    }

    /**
     * Upgrade DB if needed
     */
    public static function upgrade_if_needed(): void {
        $current = (int) get_option( 'lc_db_version', 0 );
        $target  = 1;

        if ( $current < $target ) {
            self::create_tables();
            update_option( 'lc_db_version', $target, false );
        }
    }

    /**
     * Get info about tables
     */
    public static function get_table_info(): array {
        global $wpdb;
        $info = [];

        if ( ! $wpdb instanceof wpdb ) {
            return $info;
        }

        $prefix = $wpdb->prefix . 'lc_';

        foreach ( array_keys( self::$table_schemas ) as $table ) {
            $full = $prefix . $table;
            $exists = ( $wpdb->get_var( $wpdb->prepare(
                "SHOW TABLES LIKE %s", $full
            ) ) === $full );

            if ( $exists ) {
                $rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$full`" );
                $status = $wpdb->get_row( $wpdb->prepare(
                    "SHOW TABLE STATUS LIKE %s", $full
                ) );
                $size = $status
                    ? size_format( (int) $status->Data_length + (int) $status->Index_length, 2 )
                    : 'N/A';
            } else {
                $rows = 0;
                $size = 'N/A';
            }

            $info[ $table ] = [
                'exists' => $exists,
                'rows'   => $rows,
                'size'   => $size,
            ];
        }

        return $info;
    }

    /**
     * Repair tables
     */
    public static function repair_tables(): array {
        global $wpdb;
        $results = [];

        if ( ! $wpdb instanceof wpdb ) {
            return ['error' => 'Database unavailable'];
        }

        $prefix = $wpdb->prefix . 'lc_';

        foreach ( array_keys( self::$table_schemas ) as $table ) {
            $full = $prefix . $table;
            $exists = $wpdb->get_var(
                $wpdb->prepare( "SHOW TABLES LIKE %s", $full )
            ) === $full;

            if ( ! $exists ) {
                $results[ $table ] = 'Missing';
                continue;
            }

            $res = $wpdb->query( "REPAIR TABLE `$full`" );
            $results[ $table ] = $res !== false ? 'Repaired' : 'Failed: ' . $wpdb->last_error;
        }

        return $results;
    }

    /**
     * Test connection
     */
    public static function test_connection(): bool {
        global $wpdb;
        if ( ! $wpdb instanceof wpdb ) {
            return false;
        }

        try {
            return $wpdb->get_var( 'SELECT 1' ) === '1';
        } catch ( Throwable ) {
            return false;
        }
    }

    /**
     * Get size info
     */
    public static function get_size_info(): array {
        global $wpdb;
        $sizes = [];

        if ( ! $wpdb instanceof wpdb ) {
            return $sizes;
        }

        $prefix = $wpdb->prefix . 'lc_';

        foreach ( array_keys( self::$table_schemas ) as $table ) {
            $full = $prefix . $table;
            $status = $wpdb->get_row(
                $wpdb->prepare( "SHOW TABLE STATUS LIKE %s", $full )
            );

            if ( $status ) {
                $sizes[ $table ] = [
                    'rows'       => (int) $status->Rows,
                    'data_size'  => (int) $status->Data_length,
                    'index_size' => (int) $status->Index_length,
                ];
            }
        }

        return $sizes;
    }
}

}
