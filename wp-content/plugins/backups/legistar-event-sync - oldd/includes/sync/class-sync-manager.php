<?php
/**
 * Sync Manager Class
 *
 * Orchestrates the complete sync workflow from API to TEC
 *
 * @package Legistar_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Manages the complete sync process
 */
class Legistar_Sync_Sync_Manager {
    
    /**
     * Sync lock to prevent concurrent syncs
     *
     * @var bool
     */
    private $sync_lock = false;
    
    /**
     * API client
     *
     * @var Legistar_Sync_API
     */
    private $api;
    
    /**
     * Event processor
     *
     * @var Legistar_Sync_Event_Processor
     */
    private $processor;
    
    /**
     * Event creator
     *
     * @var Legistar_Sync_TEC_Event_Creator
     */
    private $creator;
    
    /**
     * TEC compatibility checker
     *
     * @var Legistar_Sync_TEC_Compatibility
     */
    private $tec_compat;
    
    /**
     * Constructor
     */
    public function __construct() {
        require_once LEGISTAR_SYNC_INCLUDES_DIR . 'api/class-legistar-api.php';
        require_once LEGISTAR_SYNC_INCLUDES_DIR . 'sync/class-event-processor.php';
        require_once LEGISTAR_SYNC_INCLUDES_DIR . 'tec/class-tec-event-creator.php';
        
        $this->api = new Legistar_Sync_API();
        $this->processor = new Legistar_Sync_Event_Processor();
        $this->creator = new Legistar_Sync_TEC_Event_Creator();
        $this->tec_compat = new Legistar_Sync_TEC_Compatibility();
    }
    
    /**
     * Perform full sync of all jurisdictions
     *
     * @return array Sync results
     */
    public function perform_full_sync() {
        // Check for sync lock
        if ( $this->sync_lock ) {
            Legistar_Sync_Logger::warning( 'Sync already in progress' );
            return [
                'error' => __( 'Sync already in progress', 'legistar-sync' ),
            ];
        }
        
        // Check TEC is active
        if ( ! $this->tec_compat->is_tec_active() ) {
            Legistar_Sync_Logger::error( 'Sync attempted but TEC is not active' );
            return [
                'error' => __( 'The Events Calendar is not active', 'legistar-sync' ),
            ];
        }
        
        $this->sync_lock = true;
        $start_time = microtime( true );
        
        Legistar_Sync_Logger::info( '========== STARTING FULL SYNC ==========' );
        
        // Get enabled jurisdictions
        $jurisdictions = get_option( 'legistar_enabled_jurisdictions', [ 'madison', 'dane' ] );
        
        if ( empty( $jurisdictions ) ) {
            $jurisdictions = [ 'madison', 'dane' ];
        }
        
        // Initialize results
        $total_results = [
            'duration' => 0,
            'timestamp' => time(),
            'success' => true,
            'results' => [],
        ];
        
        // Sync each jurisdiction
        foreach ( $jurisdictions as $jurisdiction ) {
            $jurisdiction = sanitize_key( $jurisdiction );
            
            Legistar_Sync_Logger::info( "Syncing jurisdiction: $jurisdiction" );
            
            $jurisdiction_results = $this->sync_jurisdiction( $jurisdiction );
            $total_results['results'][ $jurisdiction ] = $jurisdiction_results;
            
            // If any jurisdiction fails critically, mark overall sync as failed
            if ( isset( $jurisdiction_results['critical_error'] ) ) {
                $total_results['success'] = false;
            }
        }
        
        // Calculate duration
        $duration = round( microtime( true ) - $start_time, 2 );
        $total_results['duration'] = $duration;
        
        // Save results
        update_option( 'legistar_last_sync', time() );
        update_option( 'legistar_last_sync_result', $total_results );
        
        // Update statistics
        $this->update_sync_statistics( $total_results );
        
        // Clear TEC cache
        $this->clear_tec_cache();
        
        $this->sync_lock = false;
        
        Legistar_Sync_Logger::info( "========== SYNC COMPLETED in {$duration}s ==========" );
        
        return $total_results;
    }
    
    /**
     * Sync a single jurisdiction
     *
     * @param string $jurisdiction Jurisdiction to sync
     * @return array Sync results for jurisdiction
     */
    private function sync_jurisdiction( $jurisdiction ) {
        $results = [
            'total' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'errors' => 0,
            'api_fetch_time' => 0,
            'process_time' => 0,
            'sync_time' => 0,
        ];
        
        // Step 1: Fetch from API
        $api_start = microtime( true );
        
        $api_params = [
            'days' => get_option( 'legistar_days_forward', 90 ),
            'past' => get_option( 'legistar_days_back', 0 ) > 0 ? 'true' : 'false',
            'future' => 'true',
            'limit' => 200,
            'detailed' => '0',
        ];
        
        $api_result = $this->api->fetch_events( $jurisdiction, $api_params );
        $results['api_fetch_time'] = round( microtime( true ) - $api_start, 2 );
        
        if ( ! $api_result['success'] ) {
            Legistar_Sync_Logger::error( "API fetch failed for $jurisdiction", [
                'error' => $api_result['error'],
            ] );
            
            $results['critical_error'] = $api_result['error'];
            return $results;
        }
        
        $results['total'] = count( $api_result['events'] );
        
        if ( $results['total'] === 0 ) {
            Legistar_Sync_Logger::info( "No events found for $jurisdiction" );
            return $results;
        }
        
        Legistar_Sync_Logger::info( "Fetched {$results['total']} events for $jurisdiction" );
        
        // Step 2: Process events
        $process_start = microtime( true );
        $processed_events = $this->processor->process_batch( 
            $api_result['events'], 
            $jurisdiction 
        );
        $results['process_time'] = round( microtime( true ) - $process_start, 2 );
        
        $results['skipped'] = $results['total'] - count( $processed_events );
        
        if ( empty( $processed_events ) ) {
            Legistar_Sync_Logger::warning( "All events skipped for $jurisdiction" );
            return $results;
        }
        
        Legistar_Sync_Logger::info( "Processed " . count( $processed_events ) . " events for $jurisdiction" );
        
        // Step 3: Sync to TEC
        $sync_start = microtime( true );
        
        foreach ( $processed_events as $processed_event ) {
            // Check if event exists and needs update
            $status = $this->processor->check_event_status( $processed_event );
            
            try {
                if ( $status['action'] === 'create' ) {
                    $result = $this->creator->create( $processed_event );
                    
                    if ( $result !== false ) {
                        $results['created']++;
                    } else {
                        $results['errors']++;
                    }
                    
                } elseif ( $status['action'] === 'update' ) {
                    $result = $this->creator->update( $status['post_id'], $processed_event );
                    
                    if ( $result !== false ) {
                        $results['updated']++;
                    } else {
                        $results['errors']++;
                    }
                    
                } else {
                    // Unchanged
                    $results['unchanged']++;
                }
                
            } catch ( Exception $e ) {
                Legistar_Sync_Logger::error( "Exception during sync", [
                    'jurisdiction' => $jurisdiction,
                    'event_id' => $processed_event['id'],
                    'error' => $e->getMessage(),
                ] );
                $results['errors']++;
            }
        }
        
        $results['sync_time'] = round( microtime( true ) - $sync_start, 2 );
        
        Legistar_Sync_Logger::success( "Jurisdiction sync completed: $jurisdiction", $results );
        
        return $results;
    }
    
    /**
     * Sync a specific event by Legistar ID
     *
     * @param string $legistar_event_id Legistar event ID (e.g., madison-12345)
     * @return array|false Result or false on failure
     */
    public function sync_single_event( $legistar_event_id ) {
        // Parse jurisdiction from event ID
        if ( ! preg_match( '/^(madison|dane)-\d+$/', $legistar_event_id, $matches ) ) {
            Legistar_Sync_Logger::error( 'Invalid event ID format', [
                'event_id' => $legistar_event_id,
            ] );
            return false;
        }
        
        $jurisdiction = $matches[1];
        
        Legistar_Sync_Logger::info( "Syncing single event: $legistar_event_id" );
        
        // Fetch from API (we need to fetch all and filter - API doesn't support single event)
        $api_result = $this->api->fetch_events( $jurisdiction, [
            'days' => 365,
            'past' => 'true',
            'future' => 'true',
            'limit' => 500,
        ] );
        
        if ( ! $api_result['success'] ) {
            Legistar_Sync_Logger::error( 'API fetch failed for single event', [
                'event_id' => $legistar_event_id,
                'error' => $api_result['error'],
            ] );
            return false;
        }
        
        // Find the specific event
        $event_data = null;
        foreach ( $api_result['events'] as $event ) {
            if ( isset( $event['event_id'] ) && $event['event_id'] === $legistar_event_id ) {
                $event_data = $event;
                break;
            }
        }
        
        if ( ! $event_data ) {
            Legistar_Sync_Logger::error( 'Event not found in API response', [
                'event_id' => $legistar_event_id,
            ] );
            return false;
        }
        
        // Process the event
        $processed = $this->processor->process( $event_data, $jurisdiction );
        
        if ( ! $processed ) {
            Legistar_Sync_Logger::error( 'Event processing failed', [
                'event_id' => $legistar_event_id,
            ] );
            return false;
        }
        
        // Check if exists
        $status = $this->processor->check_event_status( $processed );
        
        // Create or update
        if ( $status['action'] === 'create' ) {
            return $this->creator->create( $processed );
        } elseif ( $status['action'] === 'update' ) {
            return $this->creator->update( $status['post_id'], $processed );
        } else {
            return [
                'id' => $status['post_id'],
                'action' => 'unchanged',
                'legistar_id' => $legistar_event_id,
            ];
        }
    }
    
    /**
     * Update sync statistics
     *
     * @param array $results Sync results
     */
    private function update_sync_statistics( $results ) {
        $stats = get_option( 'legistar_sync_stats', [] );
        
        // Add current sync to stats
        $stats[] = [
            'timestamp' => $results['timestamp'],
            'duration' => $results['duration'],
            'success' => $results['success'],
            'summary' => $this->get_results_summary( $results ),
        ];
        
        // Keep only last 30 syncs
        if ( count( $stats ) > 30 ) {
            $stats = array_slice( $stats, -30 );
        }
        
        update_option( 'legistar_sync_stats', $stats );
    }
    
    /**
     * Get summary from results
     *
     * @param array $results Sync results
     * @return array Summary data
     */
    private function get_results_summary( $results ) {
        $summary = [
            'total' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];
        
        if ( isset( $results['results'] ) ) {
            foreach ( $results['results'] as $jurisdiction_results ) {
                foreach ( [ 'total', 'created', 'updated', 'unchanged', 'skipped', 'errors' ] as $key ) {
                    if ( isset( $jurisdiction_results[ $key ] ) ) {
                        $summary[ $key ] += $jurisdiction_results[ $key ];
                    }
                }
            }
        }
        
        return $summary;
    }
    
    /**
     * Clear TEC cache after sync
     */
    private function clear_tec_cache() {
        if ( function_exists( 'tribe_events_delete_calendar_cache' ) ) {
            tribe_events_delete_calendar_cache();
            Legistar_Sync_Logger::info( 'Cleared TEC cache' );
        }
        
        // Clear venue cache
        if ( isset( $this->creator ) ) {
            $venue_manager = new Legistar_Sync_TEC_Venue_Manager();
            $venue_manager->clear_cache();
        }
    }
    
    /**
     * Get sync status
     *
     * @return array Current sync status
     */
    public function get_sync_status() {
        return [
            'is_locked' => $this->sync_lock,
            'last_sync' => get_option( 'legistar_last_sync', 0 ),
            'last_results' => get_option( 'legistar_last_sync_result', [] ),
            'next_scheduled' => wp_next_scheduled( 'legistar_daily_sync' ),
            'auto_sync_enabled' => get_option( 'legistar_auto_sync_enabled', true ),
        ];
    }
    
    /**
     * Verify sync configuration
     *
     * @return array Verification results
     */
    public function verify_configuration() {
        $issues = [];
        $warnings = [];
        
        // Check TEC
        if ( ! $this->tec_compat->is_tec_active() ) {
            $issues[] = __( 'The Events Calendar is not active', 'legistar-sync' );
        }
        
        // Check jurisdictions
        $jurisdictions = get_option( 'legistar_enabled_jurisdictions', [] );
        if ( empty( $jurisdictions ) ) {
            $warnings[] = __( 'No jurisdictions enabled (will default to Madison and Dane)', 'legistar-sync' );
        }
        
        // Check cron
        if ( ! wp_next_scheduled( 'legistar_daily_sync' ) ) {
            $warnings[] = __( 'Automatic sync is not scheduled', 'legistar-sync' );
        }
        
        // Check API connectivity
        $api_test = $this->api->fetch_events( 'madison', [
            'days' => 1,
            'limit' => 1,
        ] );
        
        if ( ! $api_test['success'] ) {
            $issues[] = sprintf(
                /* translators: %s: Error message */
                __( 'API test failed: %s', 'legistar-sync' ),
                $api_test['error']
            );
        }
        
        return [
            'is_valid' => empty( $issues ),
            'issues' => $issues,
            'warnings' => $warnings,
            'api_reachable' => $api_test['success'],
        ];
    }
    
    /**
     * Get sync statistics
     *
     * @return array Statistics data
     */
    public function get_statistics() {
        global $wpdb;
        
        $stats = [
            'total_syncs' => 0,
            'successful_syncs' => 0,
            'failed_syncs' => 0,
            'average_duration' => 0,
            'total_events_synced' => 0,
            'last_30_days' => [],
        ];
        
        $sync_stats = get_option( 'legistar_sync_stats', [] );
        
        if ( ! empty( $sync_stats ) ) {
            $stats['total_syncs'] = count( $sync_stats );
            
            $durations = [];
            $events_synced = 0;
            
            foreach ( $sync_stats as $sync ) {
                if ( $sync['success'] ) {
                    $stats['successful_syncs']++;
                } else {
                    $stats['failed_syncs']++;
                }
                
                $durations[] = $sync['duration'];
                
                if ( isset( $sync['summary']['created'] ) ) {
                    $events_synced += $sync['summary']['created'];
                }
                if ( isset( $sync['summary']['updated'] ) ) {
                    $events_synced += $sync['summary']['updated'];
                }
            }
            
            if ( ! empty( $durations ) ) {
                $stats['average_duration'] = round( array_sum( $durations ) / count( $durations ), 2 );
            }
            
            $stats['total_events_synced'] = $events_synced;
            $stats['last_30_days'] = array_slice( $sync_stats, -30 );
        }
        
        // Add current event counts
        $stats['current_events'] = [
            'total' => wp_count_posts( 'tribe_events' )->publish ?? 0,
            'legistar' => $wpdb->get_var(
                "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} 
                 WHERE meta_key = '_legistar_event_id'"
            ),
            'madison' => $wpdb->get_var(
                "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} 
                 WHERE meta_key = '_legistar_jurisdiction' 
                 AND meta_value = 'madison'"
            ),
            'dane' => $wpdb->get_var(
                "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} 
                 WHERE meta_key = '_legistar_jurisdiction' 
                 AND meta_value = 'dane'"
            ),
        ];
        
        return $stats;
    }
    
    /**
     * Test sync without saving
     *
     * @param string $jurisdiction Jurisdiction to test
     * @return array Test results
     */
    public function dry_run( $jurisdiction = 'madison' ) {
        Legistar_Sync_Logger::info( "Running dry run for $jurisdiction" );
        
        $results = [
            'success' => true,
            'api_test' => null,
            'processing_test' => null,
            'sample_processed_event' => null,
        ];
        
        // Test API
        $api_result = $this->api->fetch_events( $jurisdiction, [
            'days' => 7,
            'limit' => 5,
        ] );
        
        $results['api_test'] = [
            'success' => $api_result['success'],
            'count' => $api_result['count'] ?? 0,
            'error' => $api_result['error'] ?? null,
        ];
        
        if ( ! $api_result['success'] ) {
            $results['success'] = false;
            return $results;
        }
        
        // Test processing
        if ( ! empty( $api_result['events'] ) ) {
            $first_event = $api_result['events'][0];
            $processed = $this->processor->process( $first_event, $jurisdiction );
            
            $results['processing_test'] = [
                'success' => $processed !== false,
                'sample_event_id' => $processed['id'] ?? null,
            ];
            
            $results['sample_processed_event'] = $processed;
        }
        
        return $results;
    }
}