<?php
class LC_Cron {

    static function schedule() {
        if(!wp_next_scheduled('lc_ingest_cron')){
            wp_schedule_event(time(), 'hourly', 'lc_ingest_cron');
        }
        add_action('lc_ingest_cron', [__CLASS__, 'run']);
    }

    static function run() {
        LC_Ingestor::ingest_all();
    }
}
