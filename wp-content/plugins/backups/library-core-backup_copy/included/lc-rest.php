<?php
class LC_REST {

    static function register() {
        register_rest_route('library-core/v1','/events',[
            'methods'=>'GET',
            'callback'=>[__CLASS__,'get_events']
        ]);
    }

    static function get_events($request){
        $posts = get_posts(['post_type'=>'wp_events','posts_per_page'=>-1]);
        return array_map(function($p){
            return [
                'title'=>$p->post_title,
                'description'=>$p->post_content,
                'start_datetime'=>get_post_meta($p->ID,'start_datetime',true),
                'end_datetime'=>get_post_meta($p->ID,'end_datetime',true),
                'location'=>get_post_meta($p->ID,'location',true),
                'source'=>get_post_meta($p->ID,'source',true),
                'url'=>get_post_meta($p->ID,'url',true),
                'tags'=>maybe_unserialize(get_post_meta($p->ID,'tags',true))
            ];
        },$posts);
    }
}
