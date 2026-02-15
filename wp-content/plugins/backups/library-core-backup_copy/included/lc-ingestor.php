<?php
class LC_Ingestor {

    // Utility: log messages safely
    private static function log($msg){
        error_log("Library-Core: $msg");
    }

    static function fetch_legistar() {
        $events = []; // TODO: fetch from API

        // Example per-event logging
        foreach($events as $i => $e){
            // pretend save logic
            $title = $e['title'] ?? 'Untitled';
            $saved = wp_insert_post([
                'post_type'=>'wp_events',
                'post_title'=>$title,
                'post_content'=>$e['description'] ?? '',
                'meta_input'=>[
                    'start_datetime'=>$e['start_datetime'] ?? '',
                    'end_datetime'=>$e['end_datetime'] ?? '',
                    'location'=>$e['location'] ?? '',
                    'source'=>$e['source'] ?? 'legistar',
                    'url'=>$e['url'] ?? '',
                    'tags'=>$e['tags'] ?? []
                ]
            ]);
            if($saved) self::log("Legistar event saved: $title");
            else self::log("Legistar event skipped: $title");
        }
        return $events;
    }

    static function fetch_scraper() {
        $events = []; // TODO: fetch scraper fallback
        foreach($events as $i=>$e){
            $title = $e['title'] ?? 'Untitled';
            $saved = wp_insert_post([
                'post_type'=>'wp_events',
                'post_title'=>$title,
                'post_content'=>$e['description'] ?? '',
                'meta_input'=>[
                    'start_datetime'=>$e['start_datetime'] ?? '',
                    'end_datetime'=>$e['end_datetime'] ?? '',
                    'location'=>$e['location'] ?? '',
                    'source'=>$e['source'] ?? 'scraper',
                    'url'=>$e['url'] ?? '',
                    'tags'=>$e['tags'] ?? []
                ]
            ]);
            if($saved) self::log("Scraper event saved: $title");
            else self::log("Scraper event skipped: $title");
        }
        return $events;
    }

    static function fetch_catalog($sources=[]){
        $events = []; // TODO: fetch catalog sources
        foreach($events as $i=>$e){
            $title = $e['title'] ?? 'Untitled';
            $saved = wp_insert_post([
                'post_type'=>'wp_events',
                'post_title'=>$title,
                'post_content'=>$e['description'] ?? '',
                'meta_input'=>[
                    'start_datetime'=>$e['start_datetime'] ?? '',
                    'end_datetime'=>$e['end_datetime'] ?? '',
                    'location'=>$e['location'] ?? '',
                    'source'=>$e['source'] ?? 'catalog',
                    'url'=>$e['url'] ?? '',
                    'tags'=>$e['tags'] ?? []
                ]
            ]);
            if($saved) self::log("Catalog event saved: $title");
            else self::log("Catalog event skipped: $title");
        }
        return $events;
    }

    static function ingest_all($sources=[]){
        self::fetch_legistar();
        self::fetch_scraper();
        self::fetch_catalog($sources);
        update_option('lc_last_ingest', date('c'));
        self::log("Ingestion complete at ".date('c'));
    }
}


