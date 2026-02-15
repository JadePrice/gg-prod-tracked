<?php
/**
 * Database setup and migrations for Library Core
 * Uses Universal Event format as canonical structure
 */
class LC_DB {
    
    private static $table_schemas = [
        'events' => "
            CREATE TABLE `%sevents` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `event_uuid` char(36) NOT NULL UNIQUE,
                
                -- Core Universal Event fields (required)
                `event_id` varchar(255) NOT NULL COMMENT 'Original event ID from source',
                `title` text NOT NULL,
                `datetime` datetime NOT NULL COMMENT 'Event date and time',
                `location` text NOT NULL COMMENT 'Physical or virtual location',
                `jurisdiction` varchar(100) NOT NULL COMMENT 'e.g., us:federal, us:wi:state, us:wi:dane:county',
                `source_url` text NOT NULL COMMENT 'URL to original source',
                
                -- Date/time breakdown
                `date_original` date COMMENT 'Original date string from source',
                `time_original` time COMMENT 'Original time string from source',
                
                -- Virtual meeting fields
                `virtual_links` json COMMENT 'Array of virtual meeting URLs',
                `virtual` tinyint(1) DEFAULT 0 COMMENT '1 if fully virtual',
                `hybrid` tinyint(1) DEFAULT 0 COMMENT '1 if hybrid event',
                
                -- Status flags
                `canceled` tinyint(1) DEFAULT 0 COMMENT '1 if event was canceled',
                
                -- Document links (Rosetta Stone: repurpose for all event types)
                `agenda_url` text COMMENT 'URL to agenda (or equivalent primary document)',
                `accessible_agenda_url` text COMMENT 'URL to accessible version',
                `minutes_url` text COMMENT 'URL to minutes (or outcome document)',
                `video_url` text COMMENT 'URL to recording',
                `ical_url` text COMMENT 'URL to iCal feed',
                `details_url` text COMMENT 'URL to details page',
                
                -- Metadata
                `scraped_year` year NOT NULL COMMENT 'Year event was scraped',
                `timezone` varchar(50) NOT NULL DEFAULT 'UTC',
                `timezone_offset` varchar(10) COMMENT 'e.g., -05:00',
                `version` int unsigned NOT NULL DEFAULT 1 COMMENT 'Source system version',
                `first_seen` datetime NOT NULL COMMENT 'When first ingested',
                `last_updated` datetime NOT NULL COMMENT 'When last updated in source',
                
                -- Additional API fields (source-specific)
                `body_id` int unsigned COMMENT 'Legistar body_id or equivalent',
                `event_guid` varchar(255) COMMENT 'Source system GUID',
                `last_modified` datetime COMMENT 'Source system last modified',
                
                -- Library Core metadata
                `source_system` varchar(50) NOT NULL COMMENT 'congress_gov, legiscan, legistar, etc.',
                `event_type` varchar(50) NOT NULL COMMENT 'meeting, hearing, vote, session, etc.',
                `normalized_data` json NOT NULL COMMENT 'Full normalized event data',
                `raw_data` longblob COMMENT 'Compressed raw data',
                `raw_format` varchar(20) COMMENT 'json, xml, pdf, html, etc.',
                `ingestion_date` datetime NOT NULL COMMENT 'When ingested into Library Core',
                `last_checked` datetime COMMENT 'When last checked for updates',
                `next_check` datetime COMMENT 'When to check next',
                `status` varchar(20) DEFAULT 'active' COMMENT 'active, deleted, archived',
                
                -- Indexes
                INDEX `idx_event_id` (`event_id`),
                INDEX `idx_datetime` (`datetime`),
                INDEX `idx_jurisdiction_type` (`jurisdiction`, `event_type`),
                INDEX `idx_source_system` (`source_system`),
                INDEX `idx_scraped_year` (`scraped_year`),
                INDEX `idx_canceled` (`canceled`),
                UNIQUE KEY `uq_source_event` (`source_system`, `event_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",
        
        'event_versions' => "
            CREATE TABLE `%sevent_versions` (
                `version_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `event_id` bigint(20) unsigned NOT NULL,
                `version` int unsigned NOT NULL COMMENT 'Source system version',
                `normalized_data` json NOT NULL,
                `change_summary` text COMMENT 'What changed in this version',
                `created_at` datetime NOT NULL,
                INDEX `idx_event_version` (`event_id`, `version`),
                FOREIGN KEY (`event_id`) REFERENCES `%sevents`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",
        
        'event_search' => "
            CREATE TABLE `%sevent_search` (
                `event_id` bigint(20) unsigned NOT NULL PRIMARY KEY,
                `title` text NOT NULL,
                `content` longtext COMMENT 'Extracted text from all documents',
                `metadata` text COMMENT 'Keywords, topics, extracted entities',
                FULLTEXT INDEX `idx_fulltext` (`title`, `content`, `metadata`),
                FOREIGN KEY (`event_id`) REFERENCES `%sevents`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",
        
        'event_relationships' => "
            CREATE TABLE `%sevent_relationships` (
                `relationship_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `source_event_id` bigint(20) unsigned NOT NULL,
                `target_event_id` bigint(20) unsigned NOT NULL,
                `relationship_type` varchar(50) NOT NULL COMMENT 'follows, references, amends, supersedes, etc.',
                `confidence` decimal(3,2) DEFAULT 1.00,
                `created_at` datetime NOT NULL,
                `updated_at` datetime,
                INDEX `idx_source` (`source_event_id`, `relationship_type`),
                INDEX `idx_target` (`target_event_id`, `relationship_type`),
                UNIQUE KEY `uq_relationship` (`source_event_id`, `target_event_id`, `relationship_type`),
                FOREIGN KEY (`source_event_id`) REFERENCES `%sevents`(`id`) ON DELETE CASCADE,
                FOREIGN KEY (`target_event_id`) REFERENCES `%sevents`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",
        
        'ingestion_queue' => "
            CREATE TABLE `%singestion_queue` (
                `queue_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `source_system` varchar(50) NOT NULL,
                `operation` varchar(50) NOT NULL COMMENT 'initial, update, reprocess, backfill',
                `parameters` json NOT NULL,
                `status` varchar(20) DEFAULT 'pending' COMMENT 'pending, processing, completed, failed',
                `priority` tinyint DEFAULT 5,
                `attempts` tinyint DEFAULT 0,
                `last_attempt` datetime,
                `next_attempt` datetime,
                `result` json COMMENT 'Result data including counts',
                `created_at` datetime NOT NULL,
                INDEX `idx_status_priority` (`status`, `priority`),
                INDEX `idx_next_attempt` (`next_attempt`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ",
    ];
    
    /**
     * Create all tables
     */
    public static function create_tables(): void {
        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        
        global $wpdb;
        $table_prefix = $wpdb->prefix . 'lc_';
        
        foreach ( self::$table_schemas as $table => $schema ) {
            $sql = sprintf( $schema, $table_prefix, $table_prefix, $table_prefix );
            dbDelta( $sql );
        }
        
        // Set initial data version
        if ( ! get_option( 'lc_db_version' ) ) {
            update_option( 'lc_db_version', 1 );
        }
    }
    
    /**
     * Check and run upgrades if needed
     */
    public static function upgrade_if_needed(): void {
        $current_version = (int) get_option( 'lc_db_version', 0 );
        $target_version = 1; // Increment when schema changes
        
        if ( $current_version < $target_version ) {
            self::create_tables();
            update_option( 'lc_db_version', $target_version );
        }
    }
    
    /**
     * Test database connection and tables
     */
    public static function test_connection(): bool {
        global $wpdb;
        $table_prefix = $wpdb->prefix . 'lc_';
        
        try {
            // Test if main table exists and is accessible
            $result = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_prefix}events LIMIT 1" );
            return $result !== null;
        } catch ( Exception $e ) {
            return false;
        }
    }
    
    /**
     * Get database size information
     */
    public static function get_size_info(): array {
        global $wpdb;
        $table_prefix = $wpdb->prefix . 'lc_';
        
        $sizes = [];
        foreach ( array_keys( self::$table_schemas ) as $table ) {
            $full_table = $table_prefix . $table;
            $size = $wpdb->get_row( "SHOW TABLE STATUS LIKE '$full_table'" );
            if ( $size ) {
                $sizes[ $table ] = [
                    'rows' => (int) $size->Rows,
                    'data_size' => (int) $size->Data_length,
                    'index_size' => (int) $size->Index_length,
                ];
            }
        }
        
        return $sizes;
    }
}

<?php
/**
 * Database setup and migrations for Library Core
 */
class LC_DB {
    
    // ... existing table schemas ...
    
    /**
     * Check if tables exist
     */
    public static function get_table_info() {
        global $wpdb;
        $table_prefix = $wpdb->prefix . 'lc_';
        
        $tables = [
            'events',
            'event_versions',
            'event_search',
            'event_relationships',
            'ingestion_queue',
        ];
        
        $info = [];
        
        foreach ( $tables as $table ) {
            $full_table = $table_prefix . $table;
            $exists = $wpdb->get_var( "SHOW TABLES LIKE '$full_table'" ) === $full_table;
            
            if ( $exists ) {
                $row_count = $wpdb->get_var( "SELECT COUNT(*) FROM $full_table" );
                $size = $wpdb->get_row( "SHOW TABLE STATUS LIKE '$full_table'" );
                $size_formatted = size_format( $size->Data_length + $size->Index_length, 2 );
            } else {
                $row_count = 0;
                $size_formatted = 'N/A';
            }
            
            $info[ $table ] = [
                'exists' => $exists,
                'rows' => $row_count,
                'size' => $size_formatted,
            ];
        }
        
        return $info;
    }
    
    /**
     * Repair tables
     */
    public static function repair_tables() {
        global $wpdb;
        $table_prefix = $wpdb->prefix . 'lc_';
        
        $results = [];
        
        foreach ( array_keys( self::$table_schemas ) as $table ) {
            $full_table = $table_prefix . $table;
            
            // Check if table exists
            $exists = $wpdb->get_var( "SHOW TABLES LIKE '$full_table'" ) === $full_table;
            
            if ( ! $exists ) {
                $results[ $table ] = 'Does not exist';
                continue;
            }
            
            // Try to repair
            $repair_result = $wpdb->query( "REPAIR TABLE $full_table" );
            
            if ( $repair_result !== false ) {
                $results[ $table ] = 'Repaired';
            } else {
                $results[ $table ] = 'Failed: ' . $wpdb->last_error;
            }
        }
        
        return $results;
    }
    
    /**
     * Test database connection
     */
    public static function test_connection() {
        global $wpdb;
        
        try {
            // Simple test query
            $result = $wpdb->get_var( "SELECT 1" );
            return $result === '1';
        } catch ( Exception $e ) {
            return false;
        }
    }
    
    /**
     * Create tables safely
     */
    public static function create_tables() {
        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        
        global $wpdb;
        $table_prefix = $wpdb->prefix . 'lc_';
        
        $results = [];
        
        foreach ( self::$table_schemas as $table => $schema ) {
            $sql = sprintf( $schema, $table_prefix, $table_prefix, $table_prefix );
            
            // Use dbDelta which handles table creation and updates
            $result = dbDelta( $sql );
            
            $results[ $table ] = ! empty( $result );
        }
        
        // Check if all tables were created
        $all_success = array_reduce( $results, function( $carry, $item ) {
            return $carry && $item;
        }, true );
        
        if ( ! $all_success ) {
            throw new Exception( 'Some tables failed to create: ' . print_r( $results, true ) );
        }
        
        return $results;
    }
}