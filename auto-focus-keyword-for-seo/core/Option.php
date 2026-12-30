<?php
namespace Pagup\AutoFocusKeyword\Core;

class Option
{
    const NAME = 'afkw_auto-focus-keyword-for-seo';

    /** What the activation gives. */
    const START = [ 'post_types' => [ 'post', 'page' ], 'remove_settings' => false ];

    /**
     * The page and manual sync offer the activation defaults on sites without settings. A network update must not
     * start filling keywords in the editor until activation or a settings save has stored a choice on that site.
     */
    public static function all( $automatic = false )
    {
        $stored = get_option( self::NAME );

        return is_array( $stored ) ? $stored : ( $automatic ? [] : self::START );
    }

    /** Older sites may have a single type stored as a string. Booleans and nested arrays are not post type names. */
    public static function types( $types ): array
    {
        return array_values( array_unique( array_filter( (array) $types, static function ( $type ) {
            return is_string( $type ) && 1 === preg_match( '/^[a-z0-9_-]{1,20}$/D', $type );
        } ) ) );
    }

    /** Version of the exact settings from which the controls, including hidden fields, were rendered. */
    public static function revision( $stored ): string
    {
        // A read filter may add unrelated fields. Keep only the form choices and their saved generation.
        if ( is_array( $stored ) ) {
            $stored = array_intersect_key( $stored, array_flip( [ 'post_types', 'blacklist', 'disable_auto_sync', 'remove_settings', '_afkw_revision' ] ) );
            ksort( $stored );
        }
        return hash( 'sha256', false === $stored ? 'absent' : 'value:' . maybe_serialize( $stored ) );
    }

    /** Bind a form to both the stored choices and any defaults or overrides shown by WordPress. */
    private static function form_revision( $old, $shown ): string
    {
        $raw = self::revision( $old );
        $visible = self::revision( $shown );
        return $raw === $visible ? $raw : hash( 'sha256', $raw . $visible );
    }

    /** Read storage first. A race between the two reads must invalidate the form, not approve stale controls. */
    public static function form( &$revision )
    {
        $row = self::read_row();
        $shown = get_option( self::NAME );
        $old = isset( $row['option_value'] ) ? maybe_unserialize( $row['option_value'] ) : false;
        $revision = false === $row ? '' : self::form_revision( $old, $shown );
        return $shown;
    }

    /** Bypass stale copies and distinguish an empty row, an absent row (null) and a refused read (false). */
    private static function read_row()
    {
        global $wpdb;

        $previous = $wpdb->suppress_errors( true );
        try {
            $row = $wpdb->get_row( $wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::NAME
            ), ARRAY_A );
        } finally {
            $wpdb->suppress_errors( $previous );
        }

        return '' !== $wpdb->last_error ? false : $row;
    }

    /** An unsuccessful write may mean another request already saved different settings. */
    private static function forget()
    {
        foreach ( [ 'alloptions', 'notoptions', self::NAME ] as $key ) {
            wp_cache_delete( $key, 'options' );
        }
    }

    /** Site filters may add their own keys but must not discard any choice the form says was saved. */
    private static function matches( $value, array $wanted ): bool
    {
        if ( ! is_array( $value ) ) {
            return false;
        }
        foreach ( $wanted as $key => $choice ) {
            // An unchecked checkbox can be omitted by a filter or represented as false instead of null.
            if ( in_array( $key, [ 'disable_auto_sync', 'remove_settings' ], true )
                && in_array( $choice, [ null, false, '' ], true )
                && in_array( $value[ $key ] ?? null, [ null, false, '' ], true ) ) {
                continue;
            }
            if ( ! array_key_exists( $key, $value ) || $choice !== $value[ $key ] ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Activation only inserts. A settings save can replace exactly the bytes it was based on. WordPress add_option()
     * can replace an existing row after a failed read, and update_option() cannot condition its write on the old value.
     * Keep the option filters and actions, including filters that supply additional fields.
     */
    public static function save( array $wanted, string $revision, bool $activate = false ): bool
    {
        global $wpdb;

        $name = self::NAME;
        $table = $wpdb->options;
        $row = self::read_row();
        if ( false === $row || ( $activate && null !== $row ) ) {
            return false;
        }
        $insert = null === $row;
        $old = $insert ? false : maybe_unserialize( $row['option_value'] );
        if ( ! $activate ) {
            self::forget();
        }
        $shown = get_option( $name );
        if ( $table !== $wpdb->options || ( $activate && is_array( $shown ) ) ) {
            // A default_option filter is already an explicit choice. Inserting START would mask it.
            return false;
        }
        if ( ! $activate && self::form_revision( $old, $shown ) !== $revision ) {
            // The browser may resend a successful form. Acknowledge it only if every choice already agrees.
            return '' !== $revision && self::matches( $old, $wanted ) && self::matches( $shown, $wanted );
        }

        $value = sanitize_option( $name, $wanted + ( is_array( $old ) ? $old : [] ) );
        $value = apply_filters( "pre_update_option_{$name}", $value, $old, $name );
        $value = apply_filters( 'pre_update_option', $value, $name, $old );
        if ( ! self::matches( $value, $wanted ) ) {
            return false;
        }
        if ( ! $activate ) {
            // The same controls can reappear after another editor undoes a change. Keep their generation
            // in the option itself so it changes atomically with the choices, even on a first save.
            $previous_revision = isset( $old['_afkw_revision'] ) && is_int( $old['_afkw_revision'] ) ? $old['_afkw_revision'] : 0;
            if ( $previous_revision ) {
                $value['_afkw_revision'] = $previous_revision;
            }
            if ( $insert || maybe_serialize( $value ) !== $row['option_value'] ) {
                $value['_afkw_revision'] = $previous_revision + 1;
            }
        }
        $serialized = maybe_serialize( $value );
        if ( $insert || $serialized !== $row['option_value'] ) {
            if ( $insert ) {
                $autoload = function_exists( 'wp_determine_option_autoload_value' )
                    ? wp_determine_option_autoload_value( $name, $value, $serialized, null ) : 'yes';
                do_action( 'add_option', $name, $value );
            } else {
                do_action( 'update_option', $name, $old, $value );
            }
            if ( $table !== $wpdb->options ) {
                return false;
            }
            $previous = $wpdb->suppress_errors( true );
            try {
                if ( $insert ) {
                    $changed = $wpdb->query( $wpdb->prepare(
                        "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s) ON DUPLICATE KEY UPDATE option_name = option_name",
                        $name, $serialized, $autoload
                    ) );
                } else {
                    $changed = $wpdb->query( $wpdb->prepare(
                        "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST( CONVERT( option_value USING utf8mb4 ) AS BINARY ) = CAST( CONVERT( %s USING utf8mb4 ) AS BINARY )",
                        $serialized, $name, $row['option_value']
                    ) );
                }
            } finally {
                $wpdb->suppress_errors( $previous );
            }
            self::forget();
            if ( 1 !== $changed ) {
                // A concurrent copy of the same submission may have won the conditional update.
                if ( $activate || 0 !== $changed || $table !== $wpdb->options ) {
                    return false;
                }
                $now = self::read_row();
                return isset( $now['option_value'] ) && $serialized === $now['option_value']
                    && self::matches( get_option( $name ), $wanted );
            }
            if ( $insert ) {
                do_action( "add_option_{$name}", $name, $value );
                do_action( 'added_option', $name, $value );
            } else {
                do_action( "update_option_{$name}", $old, $value, $name );
                do_action( 'updated_option', $name, $old, $value );
            }
        }

        $after = self::read_row();
        if ( ! isset( $after['option_value'] ) || $serialized !== $after['option_value'] ) {
            self::forget();
            return false;
        }
        return self::matches( get_option( $name ), $wanted );
    }

    public static function get($key)
    {
        $option = static::all();

        return $option[$key];
    }

    public static function check($key)
    {
        $option = static::all();
        return isset($option[$key]) && !empty($option[$key]);
    }

    public static function valid($option, $val)
    {
        return static::check($option) && static::get($option) == $val;
    }

    public static function post_meta($key)
    {
        global $post;
        return get_post_meta($post->ID, $key, true);
    }
}
