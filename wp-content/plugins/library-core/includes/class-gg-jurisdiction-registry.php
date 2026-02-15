<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'GG_Jurisdiction_Registry' ) ) {

class GG_Jurisdiction_Registry {
    private const ALLOWED_STATE_CODE = 'wi';
    private const ALLOWED_STATE_SLUG = 'wisconsin';

    public const POLICY_STRICT_WI = 'STRICT_WI';
    public const POLICY_MIDWEST = 'MIDWEST';
    public const POLICY_FEDERAL_RELEVANCE = 'FEDERAL_RELEVANCE';

    public const REASON_MISSING_RAW_DATA_HASH = 'missing_raw_data_hash';
    public const REASON_MISSING_JURISDICTION_FIELDS = 'missing_jurisdiction_fields';
    public const REASON_OUT_OF_SCOPE_STRICT_WI = 'out_of_scope_strict_wi';
    public const REASON_OUT_OF_SCOPE_MIDWEST = 'out_of_scope_midwest';
    public const REASON_OUT_OF_SCOPE_FEDERAL_UNRELATED = 'out_of_scope_federal_unrelated';

    private const SOURCE_POLICY_MAP = [
        'legistar' => self::POLICY_STRICT_WI,
        'muckrock' => self::POLICY_MIDWEST,
        'data_gov' => self::POLICY_FEDERAL_RELEVANCE,
        'datagov' => self::POLICY_FEDERAL_RELEVANCE,
    ];

    private const MIDWEST_STATE_CODES = [ 'WI', 'MN', 'IL', 'IA', 'MI' ];
    private const FEDERAL_STATE_CODES = [ 'US', 'FEDERAL' ];

    /**
     * WI-only jurisdiction allowlist.
     */
    public static function allowed(): array {
        return [
            'state' => [ 'wisconsin' ],
            'county' => [ 'dane', 'milwaukee', 'brown', 'kenosha', 'racine' ],
            'city' => [ 'madison', 'milwaukee', 'green-bay', 'kenosha' ],
        ];
    }

    public static function midwest_states(): array {
        return self::MIDWEST_STATE_CODES;
    }

    public static function resolve_policy( $source_system ): string {
        $source = strtolower( trim( (string) $source_system ) );
        if ( $source === 'datagov' ) {
            $source = 'data_gov';
        }

        return self::SOURCE_POLICY_MAP[ $source ] ?? self::POLICY_STRICT_WI;
    }

    /**
     * Normalize jurisdiction slugs from source payloads.
     */
    public static function normalize_jurisdiction_slug( $input ): string {
        $slug = strtolower( trim( (string) $input ) );

        if ( $slug === '' ) {
            return '';
        }

        $slug = str_replace( [ '_', ' ' ], '-', $slug );
        $slug = preg_replace( '/^(county|city|state)-of-/', '', $slug );
        $slug = preg_replace( '/-county$/', '', $slug );
        $slug = preg_replace( '/[^a-z0-9-]/', '', $slug );
        $slug = preg_replace( '/-+/', '-', $slug );
        $slug = trim( $slug, '-' );

        if ( $slug === self::ALLOWED_STATE_CODE ) {
            return self::ALLOWED_STATE_SLUG;
        }

        return $slug;
    }

    /**
     * Validate source payload against policy-selected scope boundary.
     *
     * @return true|WP_Error
     */
    public static function validate( $source_system, array $record ) {
        $policy = self::resolve_policy( $source_system );

        $state_raw = trim( (string) ( $record['state'] ?? '' ) );
        $type_raw = strtolower( trim( (string) ( $record['jurisdiction_type'] ?? '' ) ) );
        $slug_raw = trim( (string) ( $record['jurisdiction_slug'] ?? '' ) );
        $metadata_text = (string) ( $record['metadata_text'] ?? '' );

        if ( $state_raw === '' || $type_raw === '' || $slug_raw === '' ) {
            return new WP_Error(
                'lc_boundary_missing_jurisdiction_fields',
                'State, jurisdiction_type, and jurisdiction_slug are required.',
                [
                    'reason_code' => self::REASON_MISSING_JURISDICTION_FIELDS,
                    'policy' => $policy,
                ]
            );
        }

        if ( ! in_array( $type_raw, self::allowed_types(), true ) ) {
            return new WP_Error(
                'lc_boundary_missing_jurisdiction_fields',
                'Jurisdiction type must be state, county, or city.',
                [
                    'reason_code' => self::REASON_MISSING_JURISDICTION_FIELDS,
                    'policy' => $policy,
                ]
            );
        }

        $state_code = self::normalize_state_code( $state_raw );
        $slug = self::normalize_jurisdiction_slug( $slug_raw );

        if ( $state_code === '' || $slug === '' ) {
            return new WP_Error(
                'lc_boundary_missing_jurisdiction_fields',
                'State and jurisdiction slug could not be normalized.',
                [
                    'reason_code' => self::REASON_MISSING_JURISDICTION_FIELDS,
                    'policy' => $policy,
                ]
            );
        }

        if ( $policy === self::POLICY_STRICT_WI ) {
            return self::validate_strict_wi( $state_code, $type_raw, $slug );
        }

        if ( $policy === self::POLICY_MIDWEST ) {
            return self::validate_midwest( $state_code );
        }

        if ( $policy === self::POLICY_FEDERAL_RELEVANCE ) {
            return self::validate_federal_relevance( $state_code, $slug, $metadata_text );
        }

        return new WP_Error(
            'lc_boundary_policy_unavailable',
            'Scope policy unavailable.',
            [
                'reason_code' => self::REASON_OUT_OF_SCOPE_STRICT_WI,
                'policy' => $policy,
            ]
        );
    }

    private static function validate_strict_wi( string $state_code, string $type, string $slug ) {
        if ( $state_code !== 'WI' ) {
            return new WP_Error(
                'lc_boundary_out_of_scope_strict_wi',
                'Record outside strict Wisconsin scope.',
                [
                    'reason_code' => self::REASON_OUT_OF_SCOPE_STRICT_WI,
                    'policy' => self::POLICY_STRICT_WI,
                    'state' => $state_code,
                ]
            );
        }

        $allowed = self::allowed();
        if ( ! in_array( $slug, $allowed[ $type ] ?? [], true ) ) {
            return new WP_Error(
                'lc_boundary_out_of_scope_strict_wi',
                'Jurisdiction slug outside strict Wisconsin allowlist.',
                [
                    'reason_code' => self::REASON_OUT_OF_SCOPE_STRICT_WI,
                    'policy' => self::POLICY_STRICT_WI,
                    'jurisdiction_type' => $type,
                    'jurisdiction_slug' => $slug,
                ]
            );
        }

        return true;
    }

    private static function validate_midwest( string $state_code ) {
        if ( in_array( $state_code, self::MIDWEST_STATE_CODES, true ) ) {
            return true;
        }

        return new WP_Error(
            'lc_boundary_out_of_scope_midwest',
            'Record outside Midwest scope.',
            [
                'reason_code' => self::REASON_OUT_OF_SCOPE_MIDWEST,
                'policy' => self::POLICY_MIDWEST,
                'state' => $state_code,
            ]
        );
    }

    private static function validate_federal_relevance( string $state_code, string $slug, string $metadata_text ) {
        if ( in_array( $state_code, self::MIDWEST_STATE_CODES, true ) ) {
            return true;
        }

        if ( in_array( $state_code, self::FEDERAL_STATE_CODES, true ) ) {
            if ( self::metadata_mentions_midwest( $metadata_text ) || self::slug_matches_wi_locality( $slug ) ) {
                return true;
            }
        }

        return new WP_Error(
            'lc_boundary_out_of_scope_federal_unrelated',
            'Federal record is not Midwest/WI relevant.',
            [
                'reason_code' => self::REASON_OUT_OF_SCOPE_FEDERAL_UNRELATED,
                'policy' => self::POLICY_FEDERAL_RELEVANCE,
                'state' => $state_code,
                'jurisdiction_slug' => $slug,
            ]
        );
    }

    private static function metadata_mentions_midwest( string $text ): bool {
        $normalized = strtolower( trim( preg_replace( '/[^a-z0-9]+/i', ' ', $text ) ) );
        if ( $normalized === '' ) {
            return false;
        }

        $keywords = [
            'wisconsin', 'minnesota', 'illinois', 'iowa', 'michigan',
            'madison', 'milwaukee', 'dane', 'kenosha', 'racine', 'brown', 'green bay',
            'midwest',
        ];

        foreach ( $keywords as $keyword ) {
            if ( strpos( ' ' . $normalized . ' ', ' ' . $keyword . ' ' ) !== false ) {
                return true;
            }
        }

        return (bool) preg_match( '/\b(wi|mn|il|ia|mi)\b/i', $normalized );
    }

    private static function slug_matches_wi_locality( string $slug ): bool {
        if ( $slug === '' ) {
            return false;
        }

        $allowed = self::allowed();
        foreach ( $allowed as $items ) {
            if ( in_array( $slug, $items, true ) ) {
                return true;
            }
        }

        return false;
    }

    private static function normalize_state_code( $state ): string {
        $state_slug = self::normalize_jurisdiction_slug( $state );
        if ( $state_slug === '' ) {
            return '';
        }

        $slug_to_code = [
            'wi' => 'WI',
            'wisconsin' => 'WI',
            'mn' => 'MN',
            'minnesota' => 'MN',
            'il' => 'IL',
            'illinois' => 'IL',
            'ia' => 'IA',
            'iowa' => 'IA',
            'mi' => 'MI',
            'michigan' => 'MI',
            'us' => 'US',
            'usa' => 'US',
            'united-states' => 'US',
            'federal' => 'FEDERAL',
        ];

        return $slug_to_code[ $state_slug ] ?? strtoupper( $state_slug );
    }

    private static function allowed_types(): array {
        return [ 'state', 'county', 'city' ];
    }

    /**
     * Stable reason codes for boundary quarantine telemetry.
     */
    public static function reason_codes(): array {
        return [
            self::REASON_MISSING_RAW_DATA_HASH,
            self::REASON_MISSING_JURISDICTION_FIELDS,
            self::REASON_OUT_OF_SCOPE_STRICT_WI,
            self::REASON_OUT_OF_SCOPE_MIDWEST,
            self::REASON_OUT_OF_SCOPE_FEDERAL_UNRELATED,
        ];
    }
}

}
