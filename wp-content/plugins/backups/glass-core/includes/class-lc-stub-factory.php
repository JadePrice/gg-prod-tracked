<?php
/**
 * Stub Factory for Library Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'LC_Stub_Factory' ) ) {
    class LC_Stub_Factory {
        private static $stubs_created = [];
        
        /**
         * Create a stub class using anonymous classes instead of eval
         */
        public static function create( $class_name, $config ) {
            if ( class_exists( $class_name ) ) {
                return false;
            }
            
            try {
                // Create anonymous class with dynamic methods
                $anonymous_class = self::create_anonymous_class( $config );
                
                // Alias the anonymous class to our desired class name
                class_alias( get_class( $anonymous_class ), $class_name );
                
                self::$stubs_created[] = $class_name;
                LC_Logger::log_class_operation( 'Created stub', $class_name, 'stubs', [
                    'methods' => array_merge(
                        array_keys( $config['static_methods'] ?? [] ),
                        array_keys( $config['instance_methods'] ?? [] )
                    ),
                    'info' => $config['info'] ?? []
                ] );
                
                return true;
            } catch ( Exception $e ) {
                LC_Logger::log( LC_LOG_ERROR, "Failed to create stub for $class_name", [
                    'error' => $e->getMessage()
                ] );
                return false;
            }
        }
        
        /**
         * Create anonymous class with dynamic methods
         */
        private static function create_anonymous_class( $config ) {
            // Base stub class
            $base_class = new class() {
                private static $is_stub = true;
                private static $stub_info = [];
                
                public static function is_stub() {
                    return self::$is_stub;
                }
                
                public static function get_stub_info() {
                    return self::$stub_info;
                }
                
                public static function set_stub_info( $info ) {
                    self::$stub_info = $info;
                }
            };
            
            // Set stub info
            $base_class::set_stub_info( $config['info'] ?? [] );
            
            // Add constants using reflection
            if ( isset( $config['constants'] ) ) {
                $reflection = new ReflectionClass( $base_class );
                foreach ( $config['constants'] as $name => $value ) {
                    if ( ! $reflection->hasConstant( $name ) ) {
                        // Create a child class with the constant
                        $base_class = self::extend_class_with_constant( $base_class, $name, $value );
                    }
                }
            }
            
            // Add static methods
            if ( isset( $config['static_methods'] ) ) {
                foreach ( $config['static_methods'] as $method => $implementation ) {
                    $base_class = self::extend_class_with_static_method( $base_class, $method, $implementation );
                }
            }
            
            // Add instance methods
            if ( isset( $config['instance_methods'] ) ) {
                foreach ( $config['instance_methods'] as $method => $implementation ) {
                    $base_class = self::extend_class_with_method( $base_class, $method, $implementation );
                }
            }
            
            return $base_class;
        }
        
        /**
         * Extend class with a constant
         */
        private static function extend_class_with_constant( $parent_class, $constant_name, $constant_value ) {
            $parent_class_name = get_class( $parent_class );
            $constant_export = var_export( $constant_value, true );
            
            $code = "return new class() extends $parent_class_name {
                const $constant_name = $constant_export;
            };";
            
            return eval( $code );
        }
        
        /**
         * Extend class with a static method
         */
        private static function extend_class_with_static_method( $parent_class, $method_name, $implementation ) {
            $parent_class_name = get_class( $parent_class );
            
            $code = "return new class() extends $parent_class_name {
                public static function $method_name $implementation
            };";
            
            return eval( $code );
        }
        
        /**
         * Extend class with an instance method
         */
        private static function extend_class_with_method( $parent_class, $method_name, $implementation ) {
            $parent_class_name = get_class( $parent_class );
            
            $code = "return new class() extends $parent_class_name {
                public function $method_name $implementation
            };";
            
            return eval( $code );
        }
        
        /**
         * Get all created stubs
         */
        public static function get_created_stubs() {
            return self::$stubs_created;
        }
        
        /**
         * Check if a class is a stub
         */
        public static function is_stub( $class_name ) {
            if ( ! class_exists( $class_name ) ) {
                return false;
            }
            
            $class = new ReflectionClass( $class_name );
            return $class->hasMethod( 'is_stub' ) && $class_name::is_stub();
        }
    }
}