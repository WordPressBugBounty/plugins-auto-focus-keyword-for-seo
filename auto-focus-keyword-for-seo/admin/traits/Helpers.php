<?php
namespace Pagup\AutoFocusKeyword\Traits;

use \Pagup\AutoFocusKeyword\Core\Option;

trait Helpers {

    /**
     * Whether the AIOSEO posts table has the dedicated focus_keyword column (AIOSEO 5.0.0 and later).
     * Read once per site; stays null while unknown (never read, or the read failed).
     *
     * @var bool|null
     */
    private $afkw_aioseo_focus_column = null;

    /**
     * Storage engine of each table a sync transaction can lock, keyed by lowercase table name. Read
     * once per site; stays null while unknown.
     *
     * @var array<string, string>|null
     */
    private $afkw_engines = null;

    /** switch_to_blog() can reuse this controller with different physical tables. */
    private $afkw_table_context = [];

    private function refresh_table_context()
    {
        global $wpdb;

        $context = [ get_current_blog_id(), $wpdb->dbname ?? null, $wpdb->prefix, $wpdb->posts, $wpdb->postmeta, $wpdb->options ];
        if ( $context !== $this->afkw_table_context ) {
            $this->afkw_table_context = $context;
            $this->afkw_engines = null;
            $this->afkw_aioseo_focus_column = null;
        }
    }

    /**
     * Whether a sync transaction of this object is open: a hook fired by its own writes does not
     * start another one.
     *
     * @var bool
     */
    private $afkw_busy = false;

    /**
     * Post types the sync covers: the ones selected in the settings, without WooCommerce products
     * (a Pro feature).
     *
     * @return string[]
     */
    public function allowed_post_types(): array
    {
        return $this->selected_post_types( Option::check('post_types') ? (array) Option::get('post_types') : [] );
    }

    /**
     * The post types of a settings value that the sync covers.
     *
     * @param mixed $allowed_post_types Post types selected in the settings.
     * @return string[]
     */
    private function selected_post_types( $allowed_post_types ): array
    {
        $allowed_post_types = is_array( $allowed_post_types ) ? $allowed_post_types : [];

        $allowed_post_types = array_diff( $allowed_post_types, [ 'product' ] );

        return array_values( array_unique( array_map( 'strval', $allowed_post_types ) ) );
    }

    public function cpts( $excludes = [] )
    {
        // All CPTs.
        $post_types = get_post_types( array(
            'public'   => true,
        ), 'objects' );
        // remove Excluded CPTs from All CPTs.
        foreach($excludes as $exclude)
        unset($post_types[$exclude]);

        $types = [];
        foreach ( $post_types as $post_type ) {
            $types[$post_type->labels->name] = $post_type->name;
        }

        return $types;
    }

    public function meta_key(): string
    {

        if( class_exists('WPSEO_Meta') ) {
            $meta_key = '_yoast_wpseo_focuskw';
        }

        elseif ( class_exists('RankMath') ) {
            $meta_key = 'rank_math_focus_keyword';
        }

        elseif ( defined( 'SEOPRESS_VERSION' ) || function_exists( 'seopress_get_service' ) ) {
            $meta_key = '_seopress_analysis_target_kw';
        }

        elseif ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
            $meta_key = 'aioseo_table';
        }

        else {
            $meta_key = '';
        }

        return $meta_key;
    }

    public function uses_aioseo_focus_keyword_storage(): bool
    {
        return $this->meta_key() === 'aioseo_table';
    }

    public function focus_keyword_provider(): string
    {
        if ( class_exists('WPSEO_Meta') ) {
            return 'Yoast SEO';
        }

        if ( class_exists('RankMath') ) {
            return 'Rank Math';
        }

        if ( defined( 'SEOPRESS_VERSION' ) || function_exists( 'seopress_get_service' ) ) {
            return 'SEOPress';
        }

        if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
            return 'All in One SEO';
        }

        return '';
    }

    /**
     * A removal must identify the provider in the log and have its reader available.
     *
     * @return string yoast, rankmath, seopress, aioseo, or '' without a supported provider.
     */
    public function focus_keyword_provider_id(): string
    {
        $ids = [
            '_yoast_wpseo_focuskw'         => 'yoast',
            'rank_math_focus_keyword'      => 'rankmath',
            '_seopress_analysis_target_kw' => 'seopress',
            'aioseo_table'                 => 'aioseo',
        ];
        $meta_key = $this->meta_key();

        return isset( $ids[ $meta_key ] ) ? $ids[ $meta_key ] : '';
    }

    /**
     * Post meta key of a meta provider.
     *
     * @param string $provider Provider identifier.
     * @return string '' for AIOSEO or an unknown identifier.
     */
    private function provider_meta_key( $provider ): string
    {
        $keys = [
            'yoast'    => '_yoast_wpseo_focuskw',
            'rankmath' => 'rank_math_focus_keyword',
            'seopress' => '_seopress_analysis_target_kw',
        ];

        return isset( $keys[ $provider ] ) ? $keys[ $provider ] : '';
    }

    /**
     * The focus keyword the active provider shows for a post.
     *
     * Yoast SEO, Rank Math and SEOPress: the first row of their post meta key, as WordPress reads it.
     * All in One SEO: the value its own reader returns for the first row of the post (AIOSEO 5: the
     * focus_keyword column, then the legacy focus keyphrase; AIOSEO 4: the focus keyphrase as stored).
     *
     * @param int $post_id Post ID.
     * @return string
     */
    public function get_focus_keyword_value( $post_id ): string
    {
        $post_id = (int) $post_id;

        if ( $post_id <= 0 ) {
            return '';
        }

        if ( $this->uses_aioseo_focus_keyword_storage() ) {
            $has_column = $this->aioseo_has_focus_keyword_column();

            if ( null === $has_column ) {
                return '';
            }

            $rows = $this->aioseo_rows( $post_id, $has_column );

            return empty( $rows ) ? '' : $this->aioseo_effective_focus_keyword( $rows[0], $has_column );
        }

        $meta_key = $this->meta_key();

        if ( $meta_key === '' ) {
            return '';
        }

        wp_cache_delete( $post_id, 'post_meta' );
        $value = get_post_meta( $post_id, $meta_key, true );

        return is_string( $value ) ? $value : '';
    }

    /* ---------------------------------------------------------------------------------------------
     * Writes and removals: one database transaction each.
     *
     * READ COMMITTED protects existing rows, not absent rows or every third-party writer. Lock
     * the post, settings, log, then provider (AIOSEO table before its translation metadata).
     * Recheck the observed state after WordPress callbacks, immediately before COMMIT. A later
     * save, including one from an older form, can still win. Never compensate after COMMIT.
     * A conflict rolls back the entire operation, including any log change.
     *
     * ------------------------------------------------------------------------------------------- */

    /**
     * Fills the focus keyword of one post from its current title, when the post still qualifies.
     *
     * The waiting list of the settings screen can be minutes old: the post may have been edited,
     * renamed, unpublished or excluded since it was fetched. Everything is read again here, locked,
     * and only a field that is still empty receives the title.
     *
     * @param int $post_id Post ID.
     * @return array{status:string,reason:string,title:string,value:string,provider:string,warning:string}
     *         Only an acknowledged COMMIT is written. A conflict or a pending log skips the post.
     *         An uncertain transaction fails and calls for review before another attempt.
     */
    public function sync_focus_keyword( $post_id ): array
    {
        return $this->locked_sync( (int) $post_id, false );
    }

    /**
     * The continuous sync of the Pro meta box (on save): the same transaction, with the rules of the
     * Pro sync (setting disable_auto_sync, post meta disable_afk) read inside it.
     *
     * @param int $post_id Post ID.
     * @return array Same shape as sync_focus_keyword().
     */
    public function pro_sync_focus_keyword( $post_id ): array
    {
        return $this->locked_sync( (int) $post_id, true );
    }

    /**
     * Fill-only write kept for the callers of 1.0.12 and earlier: the field receives the value only
     * while it is empty, in its own transaction, without any other rule and without a log entry.
     *
     * @param int    $post_id       Post ID.
     * @param string $focus_keyword Value to write.
     * @return bool Whether the value was written.
     */
    public function update_focus_keyword_value( $post_id, $focus_keyword ): bool
    {
        $post_id       = (int) $post_id;
        $focus_keyword = sanitize_text_field( (string) $focus_keyword );

        if ( $post_id <= 0 || '' === $focus_keyword || '' === $this->meta_key() ) {
            return false;
        }

        $result = $this->sync_transaction( $post_id, function () use ( $post_id, $focus_keyword ) {
            $fill = $this->fill_locked( $post_id, $focus_keyword );

            if ( 'written' === $fill['status'] ) {
                $this->verify_storage( $post_id, $fill );
            }

            return [ 'outcome' => $fill['status'] ];
        } );

        return 'written' === $result['outcome'];
    }

    /** The editor save keeps its historical title filters and entity decoding. */
    private function sync_title( $post, $pro ): string
    {
        if ( ! $post ) {
            return '';
        }

        if ( $pro ) {
            wp_cache_delete( (int) $post['ID'], 'posts' );
            $title = html_entity_decode( get_the_title( (int) $post['ID'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        } else {
            $title = $post['post_title'];
        }

        return sanitize_text_field( (string) $title );
    }

    /** Fill one eligible post and record the locations we actually changed. */
    private function locked_sync( $post_id, $pro ): array
    {
        $provider = $this->focus_keyword_provider_id();
        $title    = '';
        $result   = [ 'outcome' => 'missing' ];

        if ( $post_id > 0 && '' !== $provider ) {
            $result = $this->sync_transaction( $post_id, function () use ( $post_id, $pro, $provider, &$title ) {
                $post     = $this->lock_post( $post_id );
                $settings = $this->lock_option( 'afkw_auto-focus-keyword-for-seo' );
                $title    = $this->sync_title( $post, $pro );
                $reason   = $this->sync_rule( $post, is_array( $settings ) ? $settings : [], $title, $pro );

                if ( '' !== $reason ) {
                    return [ 'outcome' => $reason ];
                }

                if ( $pro && ( ! empty( $settings['disable_auto_sync'] ) || $this->post_opted_out( $post_id ) ) ) {
                    return [ 'outcome' => 'disabled' ];
                }

                $entries = $this->lock_log( true );
                // A previous write might still own another location, even if the visible field is now empty.
                if ( false !== $this->log_index( $entries, $post_id, $provider ) ) {
                    return [ 'outcome' => 'logged' ];
                }

                $fill = $this->fill_locked( $post_id, $title );
                if ( 'written' !== $fill['status'] ) {
                    return [ 'outcome' => $fill['status'] ];
                }

                $next = $this->log_with_entry( $entries, $post_id, $fill );
                $this->save_log( $entries, $next );

                // Both the title and the provider reader can run application callbacks.
                // Finish those reads before the last locked checks of eligibility.
                if ( $title !== $this->sync_title( $post, $pro ) ) {
                    throw new \RuntimeException( 'afkw-changed' );
                }
                $this->verify_storage( $post_id, $fill );
                $this->verify_log( $next );
                if ( $post !== $this->lock_post( $post_id )
                    || $settings !== $this->lock_option( 'afkw_auto-focus-keyword-for-seo' )
                    || ( $pro && $this->post_opted_out( $post_id ) ) || $provider !== $this->focus_keyword_provider_id() ) {
                    throw new \RuntimeException( 'afkw-changed' );
                }

                return [ 'outcome' => 'written', 'value' => $fill['value'] ];
            } );
        }

        $outcome = $result['outcome'];
        $failed  = in_array( $outcome, [ 'storage', 'engine', 'uncertain' ], true );

        return [
            'status'   => 'written' === $outcome ? 'written' : ( $failed ? 'failed' : 'skipped' ),
            'reason'   => 'written' === $outcome ? '' : $outcome,
            'title'    => $title,
            'value'    => $result['value'] ?? '',
            'provider' => $provider,
            'warning'  => $result['warning'] ?? '',
        ];
    }

    /**
     * Why a post read in the transaction does not qualify for the sync.
     *
     * @param array|null $post     Locked post row, null when the post no longer exists.
     * @param array      $settings Locked settings.
     * @param string     $title    Sanitized title.
     * @param bool       $pro      The editor save also handles non-published posts.
     * @return string '' when eligible, otherwise the reason for skipping this post.
     */
    private function sync_rule( $post, $settings, $title, $pro ): string
    {
        if ( null === $post ) {
            return 'missing';
        }

        $types     = $this->selected_post_types( isset( $settings['post_types'] ) ? $settings['post_types'] : [] );
        $blacklist = isset( $settings['blacklist'] ) ? $settings['blacklist'] : '';
        $excluded  = is_array( $blacklist ) ? $blacklist : ( '' === (string) $blacklist ? [] : explode( ',', (string) $blacklist ) );

        if ( ! in_array( (string) $post['post_type'], $types, true ) ) {
            return 'type';
        }

        if ( ! $pro && 'publish' !== $post['post_status'] ) {
            return 'status';
        }

        if ( in_array( (int) $post['ID'], array_map( 'intval', $excluded ), true ) ) {
            return 'excluded';
        }

        if ( '' === $title || '' === $this->storable_value( $title ) ) {
            return 'title';
        }

        return '';
    }

    /**
     * Whether the post opted out of the Pro continuous sync (post meta disable_afk, first row, as
     * WordPress reads it), read with a lock in the transaction.
     *
     * @param int $post_id Post ID.
     * @return bool
     * @throws \RuntimeException When the read failed.
     */
    private function post_opted_out( $post_id ): bool
    {
        $rows = $this->meta_rows_locked( $post_id, 'disable_afk' );

        return ! empty( $rows ) && (bool) reset( $rows );
    }

    /**
     * The keyword the active provider keeps for a title: AIOSEO 5 keeps at most 255 characters,
     * trimmed, and reads "0" as no keyword; the other providers keep the title as it is.
     *
     * @param string $title Sanitized title.
     * @return string '' when the provider would read no keyword.
     */
    private function storable_value( $title ): string
    {
        if ( ! $this->uses_aioseo_focus_keyword_storage() || ! $this->aioseo_has_focus_keyword_column() ) {
            return (string) $title;
        }

        $value = $this->aioseo_substring( $title );

        return empty( $value ) ? '' : $value;
    }

    /**
     * Fills the focus keyword of a locked post while the provider shows none.
     *
     * @param int    $post_id Post ID.
     * @param string $title   Sanitized title.
     * @return array status is written or present; value, and meta_id/meta_created or row_id, describe the write.
     * @throws \RuntimeException When the storage could not be read, written or checked.
     */
    private function fill_locked( $post_id, $title ): array
    {
        if ( $this->uses_aioseo_focus_keyword_storage() ) {
            return $this->aioseo_fill_locked( $post_id, $title );
        }

        return $this->meta_fill_locked( $post_id, $this->meta_key(), $title );
    }

    /**
     * Only the active provider can confirm a removal. Older clients may omit the provider
     * only for a single, unambiguous entry. The current UI also checks the entry revision.
     */
    public function remove_logged_keyword( $post_id, $provider = '', $reference = '' ): array
    {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 ) {
            return [ 'outcome' => 'missing', 'entry' => null ];
        }

        $result = $this->sync_transaction( $post_id, function () use ( $post_id, $provider, $reference ) {
            $entries = $this->lock_log();
            $index   = $this->log_index( $entries, $post_id, $provider );

            if ( false === $index ) {
                return [ 'outcome' => 'missing' ];
            }

            $entry  = $entries[ $index ];
            $source = $entry['provider'] ?? '';
            if ( ! is_string( $source ) || '' === $source || $source !== $this->focus_keyword_provider_id()
                || ! isset( $entry['value'] ) || ! is_string( $entry['value'] ) || '' === $entry['value']
                || ( '' !== $reference && $reference !== $this->log_reference( $entry ) ) ) {
                return [ 'outcome' => 'kept' ];
            }

            $check = 'aioseo' === $source
                ? $this->aioseo_clear_locked( $post_id, $entry )
                : $this->meta_clear_locked( $post_id, $this->provider_meta_key( $source ), $entry );

            $next = $entries;
            unset( $next[ $index ] );
            $next = array_values( $next );
            $this->save_log( $entries, $next );
            $this->verify_storage( $post_id, $check );
            $this->verify_log( $next );

            return [ 'outcome' => 'removed', 'entry' => $entry, 'visible' => $check['value'] ];
        } );

        if ( 'storage' === $result['outcome'] ) {
            $result['outcome'] = 'failed';
        }
        return $result + [ 'entry' => null ];
    }

    /**
     * The storage engine of the tables a transaction can lock, read once per site.
     *
     * @return array<string, string>|null Lowercase table name => lowercase engine; a table that
     *         does not exist is absent. null when the schema could not be read.
     */
    private function table_engines(): ?array
    {
        global $wpdb;

        $this->refresh_table_context();
        if ( null === $this->afkw_engines ) {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s, %s, %s)",
                $wpdb->posts,
                $wpdb->postmeta,
                $wpdb->options,
                $wpdb->prefix . 'aioseo_posts'
            ), ARRAY_A );

            if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
                return null;
            }

            $engines = [];

            foreach ( $rows as $row ) {
                $engines[ strtolower( (string) $row['table_name'] ) ] = strtolower( (string) $row['engine'] );
            }

            $this->afkw_engines = $engines;
        }

        return $this->afkw_engines;
    }

    /**
     * Whether a table gives row locks and transactions (InnoDB).
     *
     * @param string $table Table name.
     * @return bool|null null when the schema could not be read.
     */
    private function table_is_transactional( $table ): ?bool
    {
        $engines = $this->table_engines();

        if ( null === $engines ) {
            return null;
        }

        $table = strtolower( (string) $table );

        return isset( $engines[ $table ] ) && 'innodb' === $engines[ $table ];
    }

    /**
     * Checks the storage engines and selects READ COMMITTED for the next transaction.
     * Inside a transaction someone else opened, MySQL and MariaDB refuse SET TRANSACTION (error
     * 1568): that transaction is never committed by this one.
     *
     * @return string Empty when safe to start. Otherwise engine or storage.
     */
    private function prepare_sync_transaction(): string
    {
        global $wpdb;

        foreach ( [ $wpdb->posts, $wpdb->postmeta, $wpdb->options ] as $table ) {
            $transactional = $this->table_is_transactional( $table );

            if ( null === $transactional ) {
                return 'storage';
            }

            if ( ! $transactional ) {
                return 'engine';
            }
        }

        return false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' ) ? 'storage' : '';
    }

    /**
     * Only a confirmed write/removal commits. No WordPress callback runs between a
     * successful COMMIT and the decision to stop rolling back. There is no write retry.
     */
    private function sync_transaction( $post_id, callable $operation ): array
    {
        global $wpdb;

        if ( $this->afkw_busy ) {
            return [ 'outcome' => 'busy' ];
        }

        $this->afkw_busy = true;
        try {
            $refusal = $this->prepare_sync_transaction();
        } catch ( \Throwable $error ) {
            $refusal = 'storage';
        }
        if ( '' !== $refusal ) {
            // No START attempted. In particular, never roll back a caller's transaction.
            $this->afkw_busy = false;
            return [ 'outcome' => $refusal ];
        }

        $committing = false;
        $committed  = false;
        try {
            if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
                throw new \RuntimeException( 'afkw-storage' );
            }

            $result = $operation();
            if ( in_array( $result['outcome'], [ 'written', 'removed' ], true ) ) {
                $committing = true;
                $committed  = false !== $wpdb->query( 'COMMIT' );
            }
        } catch ( \Throwable $error ) {
            $result = [ 'outcome' => 'storage' ];
            if ( 'afkw-changed' === $error->getMessage() ) {
                $result['outcome'] = 'changed';
            } elseif ( 'afkw-engine' === $error->getMessage() ) {
                $result['outcome'] = 'engine';
            }
        }

        if ( ! $committed ) {
            $rolled_back = $this->rollback_sync_transaction();
            if ( $committing || ! $rolled_back ) {
                // An unacknowledged COMMIT cannot be disproved by a later ROLLBACK.
                $result = [ 'outcome' => 'uncertain' ];
            }
        }

        if ( ! $this->drop_sync_caches( $post_id ) ) {
            $result['warning'] = 'cache';
        }
        $this->afkw_busy = false;
        return $result;
    }

    /** On a refused ROLLBACK, discard the connection rather than reuse tentative data. */
    private function rollback_sync_transaction(): bool
    {
        global $wpdb;

        try {
            if ( false !== $wpdb->query( 'ROLLBACK' ) ) {
                return true;
            }
        } catch ( \Throwable $error ) {
            // The transaction may still be open. Do not let a later operation commit it.
        }

        try {
            $wpdb->close();
        } catch ( \Throwable $error ) {
            // The caller receives "uncertain" even when the driver cannot disconnect.
        }
        return false;
    }

    /** Cache maintenance is best effort after the database outcome has been established. */
    private function drop_sync_caches( $post_id ): bool
    {
        $ok = true;
        $keys = [
            [ $post_id, 'post_meta' ],
            [ $post_id, 'posts' ],
            [ 'alloptions', 'options' ],
            [ 'notoptions', 'options' ],
            [ 'afkw_autokeyword_logs', 'options' ],
            [ 'afkw_auto-focus-keyword-for-seo', 'options' ],
        ];
        foreach ( $keys as $key ) {
            try {
                wp_cache_delete( $key[0], $key[1] );
            } catch ( \Throwable $error ) {
                $ok = false;
            }
        }

        try {
            $this->aioseo_bust_cache();
        } catch ( \Throwable $error ) {
            $ok = false;
        }
        return $ok;
    }

    /**
     * The post row, locked until the end of the transaction.
     *
     * @param int $post_id Post ID.
     * @return array|null ID, post_title, post_status and post_type; null when the post does not exist.
     * @throws \RuntimeException When the read failed.
     */
    private function lock_post( $post_id ): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT ID, post_title, post_status, post_type FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE",
            $post_id
        ), ARRAY_A );

        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return is_array( $row ) ? $row : null;
    }

    /** Lock an existing option. READ COMMITTED does not lock a missing option. */
    private function lock_option( $name, &$absent = null )
    {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE",
            $name
        ), ARRAY_A );

        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        $absent = null === $row;
        return $absent ? false : maybe_unserialize( $row['option_value'] );
    }

    /* ---------------------------------------------------------------------------------------------
     * Post meta providers: Yoast SEO, Rank Math, SEOPress.
     * ------------------------------------------------------------------------------------------- */

    /**
     * The rows of a meta key of a post, by ascending meta ID (WordPress reads the first one), locked
     * until the end of the transaction. The key is compared byte for byte: a key that differs only by
     * case is another key for WordPress.
     *
     * @param int    $post_id  Post ID.
     * @param string $meta_key Meta key.
     * @return array<int, string|null> Raw values keyed by their immutable meta IDs, in reader order.
     * @throws \RuntimeException When the read failed.
     */
    private function meta_rows_locked( $post_id, $meta_key ): array
    {
        global $wpdb;

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT meta_id, meta_value FROM {$wpdb->postmeta}
            WHERE post_id = %d AND meta_key = %s AND CAST( meta_key AS BINARY ) = CAST( %s AS BINARY )
            ORDER BY meta_id ASC FOR UPDATE",
            $post_id,
            $meta_key,
            $meta_key
        ), ARRAY_A );

        if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return array_column( $rows, 'meta_value', 'meta_id' );
    }

    /**
     * Whether a meta value holds a keyword: a string that is not empty (NULL and '' are empty).
     *
     * @param mixed $value Raw meta value.
     * @return bool
     */
    private function meta_value_holds_keyword( $value ): bool
    {
        return is_string( $value ) && '' !== $value;
    }

    /**
     * Fills a meta key of a locked post whose first row (the one the provider reads) is empty or
     * absent: the empty first row receives the value, or the value is added as the only row. The
     * other rows stay as they are. Checked before the commit (see same_rows()).
     *
     * @param int    $post_id  Post ID.
     * @param string $meta_key Meta key.
     * @param string $title    Value to write.
     * @return array{status: string, value: string, meta_id?: int, meta_created?: bool}
     * @throws \RuntimeException When the storage could not be read, written or checked; afkw-changed when
     *                           another request added a row of the key meanwhile.
     */
    private function meta_fill_locked( $post_id, $meta_key, $title ): array
    {
        $rows = $this->meta_rows_locked( $post_id, $meta_key );

        if ( ( ! empty( $rows ) && $this->meta_value_holds_keyword( reset( $rows ) ) )
            || '' !== $this->read_meta_keyword( $post_id, $meta_key ) ) {
            return [ 'status' => 'present', 'value' => '' ];
        }

        if ( empty( $rows ) ) {
            $meta_id = (int) add_post_meta( $post_id, $meta_key, wp_slash( $title ), false );
            $created = true;
        } else {
            $meta_id = (int) key( $rows );
            $created = false;

            if ( ! update_metadata_by_mid( 'post', $meta_id, $title ) ) {
                throw new \RuntimeException( 'afkw-storage' );
            }
        }

        if ( $meta_id <= 0 ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        $after = $this->meta_rows_locked( $post_id, $meta_key );
        $this->same_rows( array_keys( $rows ), $created ? $meta_id : 0, array_keys( $after ) );

        if ( key( $after ) !== $meta_id || $after[ $meta_id ] !== $title || is_serialized( $title ) ) {
            throw new \RuntimeException( 'afkw-changed' );
        }

        return [
            'status' => 'written', 'value' => $title, 'meta_id' => $meta_id, 'meta_created' => $created,
            'key' => $meta_key, 'rows' => $after,
        ];
    }

    /**
     * The check before the commit: the rows, read again with a lock, are the rows the decision was
     * made on (still locked, so unchanged), or the one row the sync added to a key or post that had
     * none. A row another request inserted meanwhile, in front or behind, means it is writing the same
     * field: the sync yields.
     *
     * @param array $before IDs read before the write.
     * @param int   $added  ID of the row the sync added (only where $before is empty), 0 when none.
     * @param array $after  IDs read after the write.
     * @return void
     * @throws \RuntimeException afkw-changed when the rows differ.
     */
    private function same_rows( $before, $added, $after )
    {
        $expected = $added > 0 ? [ (int) $added ] : array_map( 'intval', $before );

        if ( array_map( 'intval', $after ) !== $expected ) {
            throw new \RuntimeException( 'afkw-changed' );
        }
    }

    /** A raw row check alone misses WordPress metadata filters and stale cache entries. */
    private function read_meta_keyword( $post_id, $key ): string
    {
        global $wpdb;

        wp_cache_delete( $post_id, 'post_meta' );
        $value = get_post_meta( $post_id, $key, true );
        if ( '' !== $wpdb->last_error || ( null !== $value && ! is_string( $value ) ) ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
        return (string) $value;
    }

    /** Describe the expected result before invoking any removal callbacks. */
    private function meta_clear_locked( $post_id, $meta_key, $entry ): array
    {
        $rows = $this->meta_rows_locked( $post_id, $meta_key );
        if ( '' === $meta_key || empty( $rows ) || empty( $entry['meta_id'] ) || ! is_int( $entry['meta_id'] )
            || ! isset( $entry['meta_created'] ) || ! is_bool( $entry['meta_created'] )
            || key( $rows ) !== $entry['meta_id'] || $rows[ $entry['meta_id'] ] !== $entry['value']
            || $this->read_meta_keyword( $post_id, $meta_key ) !== $entry['value'] ) {
            throw new \RuntimeException( 'afkw-changed' );
        }

        if ( $entry['meta_created'] ) {
            unset( $rows[ $entry['meta_id'] ] );
            // An identical neighbour would leave the exact same keyword visible.
            if ( reset( $rows ) === $entry['value'] ) {
                throw new \RuntimeException( 'afkw-changed' );
            }
            $ok = delete_metadata_by_mid( 'post', $entry['meta_id'] );
        } else {
            $rows[ $entry['meta_id'] ] = '';
            $ok = update_metadata_by_mid( 'post', $entry['meta_id'], '' );
        }

        if ( ! $ok ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return [ 'key' => $meta_key, 'value' => (string) reset( $rows ), 'rows' => $rows ];
    }

    /** Run after the log write and all synchronous callbacks, for both directions. */
    private function verify_storage( $post_id, $expected )
    {
        if ( isset( $expected['key'] ) ) {
            $key = $expected['key'];
            if ( $key !== $this->meta_key() || $this->read_meta_keyword( $post_id, $key ) !== $expected['value']
                || $this->meta_rows_locked( $post_id, $key ) !== $expected['rows'] ) {
                throw new \RuntimeException( 'afkw-changed' );
            }
            return;
        }

        $this->aioseo_bust_cache();
        $places = $expected['aioseo_places'];
        $column = $places['focus_keyword'];
        $this->check_aioseo_reader( $post_id, $expected['row_id'], $column, $expected['value'] );
        $rows   = $this->aioseo_rows_locked( $post_id, $column );
        if ( ! $this->uses_aioseo_focus_keyword_storage() || empty( $rows )
            || (int) $rows[0]['id'] !== $expected['row_id']
            || $this->aioseo_effective_focus_keyword( $rows[0], $column ) !== $expected['value']
            || ! $this->aioseo_matches( $rows[0], $column, $expected['value'] )
            || $rows !== $expected['rows']
            || ( null !== $expected['mirrors'] && $this->meta_rows_locked( $post_id, '_aioseo_focus_keyword' ) !== $expected['mirrors'] ) ) {
            throw new \RuntimeException( 'afkw-changed' );
        }
    }

    /* ---------------------------------------------------------------------------------------------
     * All in One SEO: the aioseo_posts table.
     * ------------------------------------------------------------------------------------------- */

    /**
     * Whether the AIOSEO posts table has the focus_keyword column.
     *
     * @return bool|null null when the schema could not be read (nothing is assumed then).
     */
    public function aioseo_has_focus_keyword_column(): ?bool
    {
        global $wpdb;

        $this->refresh_table_context();
        if ( null === $this->afkw_aioseo_focus_column ) {
            $column = $wpdb->get_var(
                $wpdb->prepare( "SHOW COLUMNS FROM {$wpdb->prefix}aioseo_posts LIKE %s", 'focus_keyword' )
            );

            if ( '' !== $wpdb->last_error ) {
                return null;
            }

            $this->afkw_aioseo_focus_column = 'focus_keyword' === $column;
        }

        return $this->afkw_aioseo_focus_column;
    }

    /**
     * The AIOSEO rows of a post, by ascending ID; AIOSEO reads the first one.
     *
     * @param int  $post_id    Post ID.
     * @param bool $has_column Whether the focus_keyword column exists.
     * @return array<int, array>|null id, keyphrases and, from AIOSEO 5, focus_keyword; null when the
     *         read failed.
     */
    private function aioseo_rows( $post_id, $has_column ): ?array
    {
        global $wpdb;

        if ( $has_column ) {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT id, focus_keyword, keyphrases FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d ORDER BY id ASC",
                $post_id
            ), ARRAY_A );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT id, keyphrases FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d ORDER BY id ASC",
                $post_id
            ), ARRAY_A );
        }

        if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
            return null;
        }

        return $rows;
    }

    /**
     * The AIOSEO rows of a post, locked until the end of the transaction (a row another request
     * creates meanwhile is caught by the check before the commit, see same_rows()).
     *
     * @param int  $post_id    Post ID.
     * @param bool $has_column Whether the focus_keyword column exists.
     * @return array<int, array>
     * @throws \RuntimeException When the read failed.
     */
    private function aioseo_rows_locked( $post_id, $has_column ): array
    {
        global $wpdb;

        if ( $has_column ) {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT id, focus_keyword, keyphrases FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d ORDER BY id ASC FOR UPDATE",
                $post_id
            ), ARRAY_A );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT id, keyphrases FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d ORDER BY id ASC FOR UPDATE",
                $post_id
            ), ARRAY_A );
        }

        if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return $rows;
    }

    /**
     * The focus keyword AIOSEO's own reader returns for a row.
     *
     * AIOSEO 5 (Post::getKeywordColumnsWithLegacyFallback()): the focus_keyword column when it is a
     * non-empty string in PHP's sense ("0" is empty), else the legacy focus keyphrase: sanitized,
     * trimmed, at most 255 characters, empty in PHP's sense counting as none. AIOSEO 4
     * (Post::getKeyphrasesDefaults()): the focus keyphrase of the keyphrases column as stored.
     *
     * @param array|null $row        Row from aioseo_rows(), or null without a row.
     * @param bool       $has_column Whether the focus_keyword column exists (AIOSEO 5).
     * @return string
     */
    private function aioseo_effective_focus_keyword( $row, $has_column ): string
    {
        if ( ! is_array( $row ) ) {
            return '';
        }

        // Native, read-only helpers on the locked projection. Calling getPost() on an
        // existing row can run migrations, including an unrelated additional-keywords write.
        $model  = '\AIOSEO\Plugin\Common\Models\Post';
        $legacy = isset( $row['keyphrases'] ) && is_string( $row['keyphrases'] ) ? json_decode( $row['keyphrases'] ) : null;
        if ( $has_column && is_callable( [ $model, 'getKeywordColumnsWithLegacyFallback' ] ) ) {
            $columns = $model::getKeywordColumnsWithLegacyFallback( (object) [
                'focus_keyword' => $row['focus_keyword'] ?? null,
                'keyphrases'    => is_object( $legacy ) ? $legacy : null,
            ] );
            return (string) ( $columns['focus_keyword'] ?? '' );
        }
        if ( ! $has_column && is_callable( [ $model, 'getKeyphrasesDefaults' ] ) && is_object( $legacy ) ) {
            $defaults = $model::getKeyphrasesDefaults( $legacy );
            $keyword  = $defaults->focus->keyphrase ?? '';
            return is_scalar( $keyword ) ? (string) $keyword : '';
        }

        // Older providers without these public helpers use the same storage semantics.
        $keyphrases = isset( $row['keyphrases'] ) && is_string( $row['keyphrases'] ) ? json_decode( $row['keyphrases'], true ) : null;

        if ( ! $has_column ) {
            if ( ! is_array( $keyphrases ) || empty( $keyphrases['focus'] ) || ! is_array( $keyphrases['focus'] )
                || ! isset( $keyphrases['focus']['keyphrase'] ) || ! is_scalar( $keyphrases['focus']['keyphrase'] ) ) {
                return '';
            }

            return (string) $keyphrases['focus']['keyphrase'];
        }

        if ( isset( $row['focus_keyword'] ) && is_string( $row['focus_keyword'] ) && ! empty( $row['focus_keyword'] ) ) {
            return $row['focus_keyword'];
        }

        if ( ! is_array( $keyphrases ) || ! isset( $keyphrases['focus'] ) || ! is_array( $keyphrases['focus'] )
            || empty( $keyphrases['focus']['keyphrase'] ) || ! is_scalar( $keyphrases['focus']['keyphrase'] ) ) {
            return '';
        }

        $keyword = trim( sanitize_text_field( (string) $keyphrases['focus']['keyphrase'] ) );

        if ( '' === $keyword ) {
            return '';
        }

        $keyword = $this->aioseo_substring( $keyword );

        return empty( $keyword ) ? '' : $keyword;
    }

    /**
     * Only a filtered model needs a full getPost() read. It can run migrations,
     * even when the field we are checking is empty. Compare the whole native
     * row around that call so a migration cannot ride along with our COMMIT.
     */
    private function aioseo_reader_row( $post_id, $row_id ): array
    {
        global $wpdb;

        $this->aioseo_bust_cache();
        $rows = aioseo()->core->db->start( 'aioseo_posts' )->where( 'post_id', $post_id )->run()->result();
        if ( '' !== $wpdb->last_error || ! is_array( $rows ) || ! isset( $rows[0]->id ) ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
        if ( (int) $rows[0]->id !== $row_id ) {
            throw new \RuntimeException( 'afkw-changed' );
        }

        return (array) $rows[0];
    }

    /** A filter may supply a keyword even for a new, unsaved model. */
    private function check_aioseo_model( $post, $post_id, $has_column, $expected )
    {
        global $wpdb;

        if ( '' !== $wpdb->last_error || ! is_object( $post ) || (int) ( $post->post_id ?? 0 ) !== $post_id ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        $legacy = wp_json_encode( $post->keyphrases ?? null );
        if ( false === $legacy ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
        $row = [ 'focus_keyword' => $post->focus_keyword ?? null, 'keyphrases' => $legacy ];
        if ( $this->aioseo_effective_focus_keyword( $row, $has_column ) !== $expected ) {
            throw new \RuntimeException( 'afkw-changed' );
        }
    }

    /** Check the provider's filtered view before a change and again after the log callbacks. */
    private function check_aioseo_reader( $post_id, $row_id, $has_column, $expected )
    {
        if ( ! has_filter( 'aioseo_get_post' ) ) {
            return;
        }

        $before = $this->aioseo_reader_row( $post_id, $row_id );
        $post   = \AIOSEO\Plugin\Common\Models\Post::getPost( $post_id );
        $this->check_aioseo_model( $post, $post_id, $has_column, $expected );
        if ( ! $post->exists() || (int) $post->id !== $row_id
            || $before !== $this->aioseo_reader_row( $post_id, $row_id ) ) {
            throw new \RuntimeException( 'afkw-changed' );
        }
    }

    /**
     * At most 255 characters, trimmed: the width of the focus_keyword column of AIOSEO 5.
     *
     * @param string $value Keyword.
     * @return string
     */
    private function aioseo_substring( $value ): string
    {
        $value = (string) $value;

        if ( function_exists( 'mb_substr' ) ) {
            return trim( mb_substr( $value, 0, 255 ) );
        }

        return trim( substr( $value, 0, 255 ) );
    }

    /**
     * The legacy keyphrases value with a new focus keyphrase. The focus keyphrase comes first, as
     * AIOSEO writes it; additional keyphrases, scores, synonyms and saved analyses are kept.
     *
     * @param mixed  $keyphrases    Raw keyphrases column.
     * @param string $focus_keyword New focus keyphrase ('' to clear it).
     * @return string
     */
    private function aioseo_keyphrases_with_focus( $keyphrases, $focus_keyword ): string
    {
        $data = ( is_string( $keyphrases ) && $keyphrases !== '' ) ? json_decode( $keyphrases ) : null;

        if ( ( ! is_object( $data ) && ! in_array( $keyphrases, [ null, '', '[]', 'null' ], true ) )
            || ( isset( $data->focus ) && ! is_object( $data->focus ) && [] !== $data->focus ) ) {
            // Never replace an unreadable payload with a new JSON object.
            throw new \RuntimeException( 'afkw-changed' );
        }
        if ( ! is_object( $data ) ) {
            $data = new \stdClass();
        }

        $focus = ( isset( $data->focus ) && is_object( $data->focus ) ) ? (array) $data->focus : [ 'score' => 0, 'analysis' => [] ];
        unset( $focus['keyphrase'] );
        $data->focus = (object) ( [ 'keyphrase' => (string) $focus_keyword ] + $focus );

        if ( ! isset( $data->additional ) ) {
            $data->additional = [];
        }

        $json = wp_json_encode( $data );
        if ( false === $json ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
        return $json;
    }

    /**
     * Stops an AIOSEO write on a table without transactions, and says whether the table exists.
     *
     * @return bool Whether the AIOSEO posts table exists.
     * @throws \RuntimeException afkw-engine when it is not InnoDB, afkw-storage when the schema could not be read.
     */
    private function aioseo_table_ready(): bool
    {
        global $wpdb;

        $engines = $this->table_engines();
        $table   = strtolower( $wpdb->prefix . 'aioseo_posts' );

        if ( null === $engines ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        if ( ! isset( $engines[ $table ] ) ) {
            return false;
        }

        if ( 'innodb' !== $engines[ $table ] ) {
            throw new \RuntimeException( 'afkw-engine' );
        }

        return true;
    }

    /**
     * Fills the AIOSEO focus keyword of a locked post whose keyword is empty for AIOSEO's reader. An
     * existing first row is updated in its two keyword places only; a post without a row gets one
     * built by AIOSEO's model, with its per-post defaults. The mirror follows, after the table.
     * Checked before the commit (see same_rows()).
     *
     * @param int    $post_id Post ID.
     * @param string $title   Sanitized title.
     * @return array{status: string, value: string, row_id?: int}
     * @throws \RuntimeException When the storage could not be read, written or checked; afkw-changed when
     *                           another request created a row of the post meanwhile.
     */
    private function aioseo_fill_locked( $post_id, $title ): array
    {
        $has_column = $this->aioseo_has_focus_keyword_column();
        $value      = $this->storable_value( $title );

        if ( null === $has_column || ! $this->aioseo_table_ready() || '' === $value ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        $rows    = $this->aioseo_rows_locked( $post_id, $has_column );
        $created = empty( $rows );

        if ( ! $created && '' !== $this->aioseo_effective_focus_keyword( $rows[0], $has_column ) ) {
            return [ 'status' => 'present', 'value' => '' ];
        }

        // Read the translation rows before the table write. A copy which is already
        // populated belongs to its author, even if it happens to equal this title.
        $mirror = $has_column && $this->aioseo_mirrors() ? $this->meta_rows_locked( $post_id, '_aioseo_focus_keyword' ) : null;
        $places = [ 'keyphrases' => true, 'focus_keyword' => $has_column, 'mirror' => null ];

        if ( $created ) {
            $row_id = $this->aioseo_create_row( $post_id, $value, $has_column );
        } else {
            $row    = $rows[0];
            $row_id = (int) $row['id'];
            $legacy = json_decode( (string) ( $row['keyphrases'] ?? '' ) );
            // A non-empty raw value can disappear through native normalization. Never adopt it.
            if ( ! in_array( $legacy->focus->keyphrase ?? '', [ '', null ], true )
                || ( $has_column && '' !== ( $row['focus_keyword'] ?? '' ) ) ) {
                return [ 'status' => 'conflict', 'value' => '' ];
            }
            $this->check_aioseo_reader( $post_id, $row_id, $has_column, '' );
            $this->aioseo_update_locked(
                $row_id,
                $this->aioseo_keyphrases_with_focus( $row['keyphrases'] ?? null, $value ),
                $value,
                $has_column
            );
        }

        if ( null !== $mirror ) {
            $places['mirror'] = $this->aioseo_fill_mirror( $post_id, $value, $mirror );
        }

        $this->aioseo_bust_cache();
        $after = $this->aioseo_rows_locked( $post_id, $has_column );
        $this->same_rows( array_column( $rows, 'id' ), $created ? $row_id : 0, array_column( $after, 'id' ) );

        if ( ! $this->aioseo_matches( $after[0], $has_column, $value )
            || $this->aioseo_effective_focus_keyword( $after[0], $has_column ) !== $value ) {
            throw new \RuntimeException( 'afkw-changed' );
        }

        return [
            'status' => 'written', 'value' => $value, 'row_id' => $row_id, 'aioseo_places' => $places,
            'rows' => $after, 'mirrors' => $mirror,
        ];
    }

    /**
     * Writes the keyword places of a locked AIOSEO row.
     *
     * @param int         $row_id        Row ID.
     * @param string|null $keyphrases    New keyphrases value (null writes NULL).
     * @param string|null $focus_keyword New focus_keyword value (null writes NULL; ignored without the column).
     * @param bool        $has_column    Whether the focus_keyword column exists.
     * @return void
     * @throws \RuntimeException When the row could not be written.
     */
    private function aioseo_update_locked( $row_id, $keyphrases, $focus_keyword, $has_column )
    {
        global $wpdb;

        $now = gmdate( 'Y-m-d H:i:s' );

        if ( $has_column ) {
            $changed = $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->prefix}aioseo_posts SET keyphrases = IF( %d = 1, NULL, %s ), focus_keyword = IF( %d = 1, NULL, %s ), updated = %s WHERE id = %d",
                null === $keyphrases ? 1 : 0,
                (string) $keyphrases,
                null === $focus_keyword ? 1 : 0,
                (string) $focus_keyword,
                $now,
                $row_id
            ) );
        } else {
            $changed = $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->prefix}aioseo_posts SET keyphrases = IF( %d = 1, NULL, %s ), updated = %s WHERE id = %d",
                null === $keyphrases ? 1 : 0,
                (string) $keyphrases,
                $now,
                $row_id
            ) );
        }

        if ( 1 !== $changed ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
    }

    /**
     * Creates the AIOSEO row of a locked post through AIOSEO's model, so that its per-post defaults apply.
     *
     * @param int    $post_id    Post ID.
     * @param string $value      Keyword to write.
     * @param bool   $has_column Whether the focus_keyword column exists.
     * @return int Row ID.
     * @throws \RuntimeException When the row could not be created.
     */
    private function aioseo_create_row( $post_id, $value, $has_column ): int
    {
        $model = '\AIOSEO\Plugin\Common\Models\Post';

        if ( ! class_exists( $model ) || ! method_exists( $model, 'getPost' ) ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        $this->aioseo_bust_cache();
        $post = call_user_func( [ $model, 'getPost' ], $post_id );

        if ( ! is_object( $post ) || ! method_exists( $post, 'exists' ) || ! method_exists( $post, 'save' ) ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        if ( $post->exists() ) {
            // Another request created the post's row since the locked read.
            throw new \RuntimeException( 'afkw-changed' );
        }

        $this->check_aioseo_model( $post, $post_id, $has_column, '' );
        $post->keyphrases = json_decode( $this->aioseo_keyphrases_with_focus( null, $value ) );

        if ( $has_column ) {
            $post->focus_keyword = $value;
        }

        $post->save();

        if ( ! isset( $post->id ) || (int) $post->id <= 0 ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return (int) $post->id;
    }

    /** Check each raw place separately. An equivalent fallback is not proof of ownership. */
    private function aioseo_matches( $row, $has_column, $value ): bool
    {
        $legacy = json_decode( (string) ( $row['keyphrases'] ?? '' ) );
        return isset( $legacy->focus->keyphrase ) && $legacy->focus->keyphrase === $value
            && ( ! $has_column || $row['focus_keyword'] === ( '' === $value ? null : $value ) );
    }

    /** Validate every recorded place before changing any of them, then recheck after save_log(). */
    private function aioseo_clear_locked( $post_id, $entry ): array
    {
        $places = $entry['aioseo_places'] ?? null;
        $column = $this->aioseo_has_focus_keyword_column();
        if ( ! $this->aioseo_table_ready() || null === $column || ! isset( $entry['row_id'] )
            || ! is_int( $entry['row_id'] ) || $entry['row_id'] <= 0 || ! is_array( $places )
            || true !== ( $places['keyphrases'] ?? null ) || $column !== ( $places['focus_keyword'] ?? null )
            || ! array_key_exists( 'mirror', $places )
            || ( $column && $this->aioseo_mirrors() ) !== is_array( $places['mirror'] ) ) {
            throw new \RuntimeException( 'afkw-changed' );
        }

        $rows  = $this->aioseo_rows_locked( $post_id, $column );
        $value = $entry['value'];
        if ( empty( $rows ) || (int) $rows[0]['id'] !== $entry['row_id']
            || ! $this->aioseo_matches( $rows[0], $column, $value )
            || $this->aioseo_effective_focus_keyword( $rows[0], $column ) !== $value ) {
            throw new \RuntimeException( 'afkw-changed' );
        }

        $this->check_aioseo_reader( $post_id, $entry['row_id'], $column, $value );
        $mirror = null;
        if ( null !== $places['mirror'] ) {
            $mirror = $this->meta_rows_locked( $post_id, '_aioseo_focus_keyword' );
            foreach ( $places['mirror'] as $id ) {
                if ( ! is_int( $id ) || $id <= 0 || ( $mirror[ $id ] ?? null ) !== $value ) {
                    throw new \RuntimeException( 'afkw-changed' );
                }
            }
        }

        $rows[0]['keyphrases'] = $this->aioseo_keyphrases_with_focus( $rows[0]['keyphrases'], '' );
        if ( $column ) {
            $rows[0]['focus_keyword'] = null;
        }
        $this->aioseo_update_locked( $entry['row_id'], $rows[0]['keyphrases'], null, $column );

        if ( null !== $mirror ) {
            foreach ( $places['mirror'] as $id ) {
                if ( $this->meta_rows_locked( $post_id, '_aioseo_focus_keyword' ) !== $mirror ) {
                    throw new \RuntimeException( 'afkw-changed' );
                }
                if ( ! update_metadata_by_mid( 'post', $id, '' ) ) {
                    throw new \RuntimeException( 'afkw-storage' );
                }
                $mirror[ $id ] = '';
            }
        }

        return [
            'value' => '', 'row_id' => $entry['row_id'], 'aioseo_places' => $places,
            'rows' => $rows, 'mirrors' => $mirror,
        ];
    }

    /**
     * Whether AIOSEO keeps a post meta copy of the focus_keyword column for translation plugins
     * (Post::getLocalizedMetaMap(), AIOSEO 5.0.6 and later).
     *
     * @return bool
     */
    private function aioseo_mirrors(): bool
    {
        $model = '\AIOSEO\Plugin\Common\Models\Post';
        if ( ! is_callable( [ $model, 'getLocalizedMetaMap' ] ) ) {
            return false;
        }
        $map = $model::getLocalizedMetaMap();
        return '_aioseo_focus_keyword' === ( $map['focus_keyword'] ?? null );
    }

    /** Fill only empty copies. Keep their IDs in the log and their expected state in memory. */
    private function aioseo_fill_mirror( $post_id, $value, &$rows ): array
    {
        $key = '_aioseo_focus_keyword';
        $ids = [];

        if ( $rows !== $this->meta_rows_locked( $post_id, $key ) ) {
            throw new \RuntimeException( 'afkw-changed' );
        }
        if ( empty( $rows ) ) {
            $id = (int) add_post_meta( $post_id, $key, wp_slash( $value ), false );
            if ( $id <= 0 ) {
                throw new \RuntimeException( 'afkw-storage' );
            }
            $ids[]       = $id;
            $rows[ $id ] = $value;
        } else {
            foreach ( $rows as $id => $stored ) {
                if ( $this->meta_value_holds_keyword( $stored ) ) {
                    continue;
                }
                if ( $ids && $rows !== $this->meta_rows_locked( $post_id, $key ) ) {
                    throw new \RuntimeException( 'afkw-changed' );
                }
                if ( ! update_metadata_by_mid( 'post', $id, $value ) ) {
                    throw new \RuntimeException( 'afkw-storage' );
                }
                $rows[ $id ] = $value;
                $ids[]       = $id;
            }
        }

        if ( $rows !== $this->meta_rows_locked( $post_id, $key ) ) {
            throw new \RuntimeException( 'afkw-changed' );
        }
        return $ids;
    }

    /**
     * Drops AIOSEO's in-memory cache of its posts table, so that its own reader sees what was written
     * here in this same request.
     *
     * @return void
     */
    private function aioseo_bust_cache()
    {
        if ( ! function_exists( 'aioseo' ) ) {
            return;
        }

        $aioseo = aioseo();

        if ( is_object( $aioseo ) && isset( $aioseo->core ) && is_object( $aioseo->core ) && isset( $aioseo->core->db )
            && is_object( $aioseo->core->db ) && method_exists( $aioseo->core->db, 'bustCache' ) ) {
            $aioseo->core->db->bustCache( 'aioseo_posts' );
        }
    }

    /* ---------------------------------------------------------------------------------------------
     * Sync log, read and written inside the transactions.
     * ------------------------------------------------------------------------------------------- */

    /** Legacy entries lack provenance but still have an article and its original title. */
    private function valid_sync_log( $entries ): bool
    {
        if ( ! is_array( $entries ) ) {
            return false;
        }
        foreach ( $entries as $entry ) {
            if ( ! is_array( $entry ) || ! isset( $entry['post_id'], $entry['post_title'] )
                || ( ! is_int( $entry['post_id'] ) && ! is_string( $entry['post_id'] ) )
                || (int) $entry['post_id'] <= 0 || (string) (int) $entry['post_id'] !== (string) $entry['post_id']
                || ! is_string( $entry['post_title'] ) ) {
                return false;
            }
            foreach ( [ 'provider', 'value', 'revision' ] as $field ) {
                if ( array_key_exists( $field, $entry ) && ! is_string( $entry[ $field ] ) ) {
                    return false;
                }
            }
            foreach ( [ 'created_at', 'updated_at' ] as $field ) {
                if ( array_key_exists( $field, $entry ) && ! is_numeric( $entry[ $field ] ) ) {
                    return false;
                }
            }
        }

        return true;
    }

    /** On the log screen only, distinguish a missing option from a failed or malformed read. */
    private function sync_log_for_display( &$problem ): array
    {
        global $wpdb;

        $problem = '';
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            'afkw_autokeyword_logs'
        ), ARRAY_A );
        if ( '' !== $wpdb->last_error ) {
            $problem = 'read';
            return [];
        }
        if ( null === $row ) {
            return [];
        }

        $entries = maybe_unserialize( $row['option_value'] );
        if ( ! $this->valid_sync_log( $entries ) ) {
            $problem = 'invalid';
            return [];
        }
        return array_values( $entries );
    }

    /**
     * A SELECT on an absent option does not serialize two first writes under READ COMMITTED.
     * Claim the unique option name without replacing a concurrent winner, then lock its contents.
     * The placeholder, if created here, is rolled back with any skipped or failed write.
     */
    private function lock_log( $create = false ): array
    {
        global $wpdb;

        $name    = 'afkw_autokeyword_logs';
        $entries = $this->lock_option( $name, $absent );
        if ( $absent && $create ) {
            $claimed = $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s) ON DUPLICATE KEY UPDATE option_name = option_name",
                $name,
                maybe_serialize( [] ),
                'no'
            ) );
            if ( false === $claimed ) {
                throw new \RuntimeException( 'afkw-storage' );
            }
            $entries = $this->lock_option( $name, $absent );
        }

        if ( $absent && ! $create ) {
            return [];
        }
        if ( ! $this->valid_sync_log( $entries ) ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return array_values( $entries );
    }

    /** Match only one entry. An old id-only client cannot choose between providers. */
    private function log_index( $entries, $post_id, $provider )
    {
        $found = false;
        foreach ( $entries as $index => $entry ) {
            if ( ! is_array( $entry ) || (int) ( $entry['post_id'] ?? 0 ) !== $post_id
                || ( '' !== $provider && $provider !== ( $entry['provider'] ?? '' ) ) ) {
                continue;
            }
            if ( false !== $found ) {
                throw new \RuntimeException( 'afkw-changed' );
            }
            $found = $index;
        }
        return $found;
    }

    /** Optimistic check for an old browser tab. The server still validates all ownership data. */
    private function log_reference( $entry ): string
    {
        return hash( 'sha256', maybe_serialize( $entry ) );
    }

    /** Only the durable proof belongs in the log, never snapshots of other authors' content. */
    private function log_with_entry( $entries, $post_id, $fill ): array
    {
        $current_time = current_time( 'timestamp' );
        $entry        = [
            'post_id'    => $post_id,
            'post_title' => $fill['value'],
            'value'      => $fill['value'],
            'provider'   => $this->focus_keyword_provider_id(),
            'created_at' => $current_time,
            'updated_at' => $current_time,
            'revision'   => bin2hex( random_bytes( 12 ) ),
        ];

        foreach ( [ 'meta_id', 'meta_created', 'row_id', 'aioseo_places' ] as $field ) {
            if ( isset( $fill[ $field ] ) ) {
                $entry[ $field ] = $fill[ $field ];
            }
        }

        $entries[] = $entry;
        return $entries;
    }

    private function verify_log( $expected )
    {
        $stored = $this->lock_option( 'afkw_autokeyword_logs' );
        if ( ! is_array( $stored ) || array_values( $stored ) !== $expected ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
    }

    private function save_log( $before, $entries )
    {
        // The option may be cached even when a previous request wrote a different value.
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        wp_cache_delete( 'afkw_autokeyword_logs', 'options' );
        $this->verify_log( $before );
        if ( ! update_option( 'afkw_autokeyword_logs', $entries ) ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
    }

    /* ---------------------------------------------------------------------------------------------
     * Coverage counter and waiting list (reads, no lock).
     * ------------------------------------------------------------------------------------------- */

    /**
     * Posts the sync covers, as the coverage counter shows them: published, of a selected type, titled
     * and not excluded, and how many of them have no focus keyword in the active provider.
     *
     * @return array{total: int, missing: int}|null null when the database could not be read.
     */
    public function focus_keyword_coverage(): ?array
    {
        $scope = $this->sync_scope();
        if ( null === $scope ) {
            return [ 'total' => 0, 'missing' => 0 ];
        }

        $scan = $this->scan_keywords( $scope, 0, 0 );
        return null === $scan ? null : [ 'total' => $scan['total'], 'missing' => $scan['missing'] ];
    }

    /** Page only after applying the same title rules as the coverage count and the write. */
    public function missing_focus_keyword_posts( $limit, $offset ): ?array
    {
        $scope = $this->sync_scope();
        if ( null === $scope || (int) $limit <= 0 ) {
            return [];
        }

        $scan = $this->scan_keywords( $scope, max( 0, (int) $offset ), (int) $limit );
        return null === $scan ? null : $scan['posts'];
    }

    /**
     * What the counter and the waiting list cover: the selected types, the excluded IDs (0 when none:
     * no post has that ID, so the clause stays valid) and the meta key of the active provider ('aioseo_table'
     * for AIOSEO, which no post meta row uses).
     *
     * @return array{types: string[], excluded: int[], key: string}|null null without a selected
     *         type or a supported provider.
     */
    private function sync_scope(): ?array
    {
        $types    = $this->allowed_post_types();
        $meta_key = $this->meta_key();

        if ( empty( $types ) || $meta_key === '' ) {
            return null;
        }

        $excluded = array_values( array_filter( $this->blacklist(), function ( $id ) {
            return $id > 0;
        } ) );

        return [
            'types'    => $types,
            'excluded' => empty( $excluded ) ? [ 0 ] : $excluded,
            'key'      => $meta_key,
        ];
    }

    /**
     * Scan in ID order, 500 rows at a time. SQL cannot apply the site's
     * sanitize_text_field filters. Count without retaining the full list,
     * or keep only the requested window of eligible posts.
     */
    private function scan_keywords( $scope, $offset, $limit ): ?array
    {
        global $wpdb;

        $aioseo = $this->uses_aioseo_focus_keyword_storage();
        $has_column = $aioseo ? $this->aioseo_has_focus_keyword_column() : false;
        if ( null === $has_column ) {
            return null;
        }

        $scan = [ 'total' => 0, 'missing' => 0, 'posts' => [] ];
        $last = 0;

        do {
            if ( ! $aioseo ) {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID AS post_id, p.post_title AS post_title, NOT EXISTS (
                        SELECT 1 FROM {$wpdb->postmeta} pm
                        WHERE pm.meta_id = (
                            SELECT MIN( pm2.meta_id ) FROM {$wpdb->postmeta} pm2
                            WHERE pm2.post_id = p.ID AND pm2.meta_key = %s AND CAST( pm2.meta_key AS BINARY ) = CAST( %s AS BINARY )
                        )
                        AND pm.meta_value IS NOT NULL AND LENGTH( pm.meta_value ) > 0
                    ) AS missing
                    FROM {$wpdb->posts} p
                    WHERE p.post_type IN (" . implode( ', ', array_fill( 0, count( $scope['types'] ), '%s' ) ) . ")
                    AND p.post_status = 'publish'
                    AND p.post_title != ''
                    AND p.ID NOT IN (" . implode( ', ', array_fill( 0, count( $scope['excluded'] ), '%d' ) ) . ")
                    AND p.ID > %d
                    ORDER BY p.ID ASC
                    LIMIT 500",
                    array_merge( [ $scope['key'], $scope['key'] ], $scope['types'], $scope['excluded'], [ $last ] )
                ), ARRAY_A );
            } elseif ( $has_column ) {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID AS post_id, p.post_title AS post_title, ap.id AS id, ap.focus_keyword AS focus_keyword, ap.keyphrases AS keyphrases
                    FROM {$wpdb->posts} p
                    LEFT JOIN {$wpdb->prefix}aioseo_posts ap
                    ON ap.id = ( SELECT MIN( ap2.id ) FROM {$wpdb->prefix}aioseo_posts ap2 WHERE ap2.post_id = p.ID )
                    WHERE p.post_type IN (" . implode( ', ', array_fill( 0, count( $scope['types'] ), '%s' ) ) . ")
                    AND p.post_status = 'publish'
                    AND p.post_title != ''
                    AND p.ID NOT IN (" . implode( ', ', array_fill( 0, count( $scope['excluded'] ), '%d' ) ) . ")
                    AND p.ID > %d
                    ORDER BY p.ID ASC
                    LIMIT 500",
                    array_merge( $scope['types'], $scope['excluded'], [ $last ] )
                ), ARRAY_A );
            } else {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID AS post_id, p.post_title AS post_title, ap.id AS id, ap.keyphrases AS keyphrases
                    FROM {$wpdb->posts} p
                    LEFT JOIN {$wpdb->prefix}aioseo_posts ap
                    ON ap.id = ( SELECT MIN( ap2.id ) FROM {$wpdb->prefix}aioseo_posts ap2 WHERE ap2.post_id = p.ID )
                    WHERE p.post_type IN (" . implode( ', ', array_fill( 0, count( $scope['types'] ), '%s' ) ) . ")
                    AND p.post_status = 'publish'
                    AND p.post_title != ''
                    AND p.ID NOT IN (" . implode( ', ', array_fill( 0, count( $scope['excluded'] ), '%d' ) ) . ")
                    AND p.ID > %d
                    ORDER BY p.ID ASC
                    LIMIT 500",
                    array_merge( $scope['types'], $scope['excluded'], [ $last ] )
                ), ARRAY_A );
            }

            if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
                return null;
            }

            foreach ( $rows as $row ) {
                $last  = (int) $row['post_id'];
                $title = sanitize_text_field( (string) $row['post_title'] );

                if ( '' === $title || '' === $this->storable_value( $title ) ) {
                    continue;
                }

                $scan['total']++;
                $missing = $aioseo
                    ? '' === $this->aioseo_effective_focus_keyword( null === $row['id'] ? null : $row, $has_column )
                    : (bool) $row['missing'];
                if ( ! $missing ) {
                    continue;
                }

                $scan['missing']++;
                if ( $limit > 0 && $scan['missing'] > $offset ) {
                    // A failed WordPress read must fail the page, never produce a partial list.
                    $post = get_post( $last );
                    if ( ! is_object( $post ) || ! isset( $post->post_title ) || '' !== $wpdb->last_error ) {
                        return null;
                    }
                    $scan['posts'][] = [ 'ID' => (string) $last, 'post_title' => (string) $post->post_title ];
                    if ( count( $scan['posts'] ) === $limit ) {
                        return $scan;
                    }
                }
            }
        } while ( 500 === count( $rows ) );

        return $scan;
    }

    /**
     * Get the list of blacklist URL's string from Options, converts it to an array, and use the array map function to convert each URL to ID.
     *
     * @return array
    */
    public function blacklist(): array
    {
        $blacklist = Option::check('blacklist') ? Option::get('blacklist') : [];

        if (empty($blacklist)) {
            return $blacklist;
        }

        $blacklist = array_map('intval', explode(',', $blacklist));

        return $blacklist;
    }

    /**
     * Get list of items with id, title, url. set $keyword to true to get yoast focus keyword
     *
     * @param array $ids
     * @param boolean $type
     * @return array $list
    */
    public function get_items($ids, $type = false)
    {
        $list = [];
        $i = 0;
        foreach ( $ids as $id) {
            // Create Array of Objects
            $post_type = ($type === true) ? " (".$this->post_type($id).")" : "";

            $title = get_the_title($id);
            $title = html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if (!empty($title)) {
                $post = [
                    'value' => $id,
                    'label' => $title . $post_type,
                ];

                array_push($list, $post);
            }

            $i++;
        }

        return $list;
    }

    /**
     * Get post type label from post type object
     *
     * @param int $post_id
     * @return string
    */
    public function post_type($post_id)
    {
        $post_type_obj = get_post_type_object( get_post_type($post_id) );
        return $post_type_obj->labels->singular_name;
    }

}
