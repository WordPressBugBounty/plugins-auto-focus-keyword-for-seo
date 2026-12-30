<?php
namespace Pagup\AutoFocusKeyword\Traits;

use \Pagup\AutoFocusKeyword\Core\Option;

trait Helpers {

    /**
     * What the database says of the tables a sync transaction can lock: see table_engines(). Read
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

        $context = [ $this->tables_now(), $wpdb->dbname ?? null ];
        if ( $context !== $this->afkw_table_context ) {
            $this->afkw_table_context = $context;
            $this->afkw_engines = null;
        }
    }

    /**
     * Whether a sync transaction of this object is open: a hook fired by its own writes does not
     * start another one.
     *
     * @var bool
     */
    private $afkw_busy = false;

    /** Where the request was on the network when the current operation started: see where_now(). */
    private $afkw_place = [];

    /** The connection on which the current transaction started: see sync_link(). */
    private $afkw_link = null;

    /** How many refused statements WordPress had noted before the current transaction: see refusals(). */
    private $afkw_noted = 0;

    /** The refusals that the current transaction is known to have survived: see transaction_lost(). */
    private $afkw_survived = [];

    /** The name of the witness of the current transaction, once it has one: see add_witness(). */
    private $afkw_witness = '';

    /** Whether that witness was stored after the end of its transaction, on its own: see add_witness(). */
    private $afkw_alone = false;

    /** What the database has refused since the current operation started, whichever attempt met it: see database_error(). */
    private $afkw_refused = [];

    /** Whether the current operation has started again: see sync_operation(). */
    private $afkw_again = false;

    /**
     * The fingerprints of what the current transaction has locked, options by name and AIOSEO rows by ID: a length and a CRC32,
     * which every server knows. MySQL has no SHA1() any more since 9.6, and no SHA2() before 5.5.5. See save_log().
     */
    private $afkw_marks = [];

    /** What the database answers to a new row whose conditions no longer hold, in its own language: see write_meta(). */
    private $afkw_no = '';

    /** The log entry that the current transaction adds (true) or takes out (false): see save_log(). */
    private $afkw_logged = null;

    /**
     * Post types the sync covers: the ones selected in the settings, without WooCommerce products
     * (a Pro feature).
     *
     * @return string[]
     */
    public function allowed_post_types(): array
    {
        return $this->selected_post_types( Option::check('post_types') ? Option::get('post_types') : [] );
    }

    /**
     * The post types of a settings value that the sync covers.
     *
     * @param mixed $allowed_post_types Post types selected in the settings.
     * @return string[]
     */
    private function selected_post_types( $allowed_post_types ): array
    {
        // Without a selected type, older settings hold an empty string. A tool that writes them itself can store anything.
        $allowed_post_types = Option::types( $allowed_post_types );

        $allowed_post_types = array_diff( $allowed_post_types, [ 'product' ] );

        return array_values( $allowed_post_types );
    }

    public function cpts( $excludes = [], $by_name = false )
    {
        // All CPTs.
        $post_types = get_post_types( array(
            'public'   => true,
        ), 'objects' );
        // remove Excluded CPTs from All CPTs.
        foreach($excludes as $exclude)
        unset($post_types[$exclude]);

        $types = [];
        $labels = [];
        foreach ( $post_types as $post_type ) {
            // A third label may already include the suffix used to distinguish two others.
            $label = (string) $post_type->labels->name;
            while ( isset( $labels[ $label ] ) ) {
                $label .= " ($post_type->name)";
            }
            $types[ $post_type->name ] = $label;
            $labels[ $label ] = $post_type->name;
        }

        // Keep the public helper's original label-to-name mapping for existing callers.
        return $by_name ? $types : $labels;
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
        if ( $this->uses_aioseo_focus_keyword_storage() ) {
            try {
                return $this->aioseo_effective_focus_keyword( $this->aioseo_native_rows( $post_id )[0] ?? [] );
            } catch ( \Throwable $error ) {
                return '';
            }
        }

        // Without a supported SEO plugin, there is no key: WordPress then answers with every metadata of the post.
        wp_cache_delete( $post_id, 'post_meta' );
        $value = get_post_meta( $post_id, $this->meta_key(), true );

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
     * A transaction can end without a word. A deadlock undoes it whole, even when it strikes the statement of a
     * callback that ignores it. wpdb opens a new connection when it loses one, then sends the failed statement again.
     * And a callback can commit on its way, as CREATE TABLE does by itself: the locks are gone, and somebody else can
     * save another value before the next statement. So each statement that gives a stored row another value carries two
     * conditions, which the database checks as it runs it:
     *
     * - the witness is there, with the number of this session. The transaction adds that row to wp_options before it writes
     *   anything of the post: once it is cancelled, or lost with its connection, the row is gone with it. Another session,
     *   on which wpdb sends a statement again, may see it and cannot use it;
     * - the stored value is still the one that was read under the locks, or the post still has no row of that key.
     *
     * WordPress and AIOSEO write by row ID alone. WordPress keeps the metadata, with its filters and its events, and
     * write_meta() adds both conditions to its statement. AIOSEO only inserts a row without a keyword, and
     * aioseo_model() keeps it from writing when it is only asked to read.
     *
     * The witness goes last, right before the COMMIT.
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
     * @return array{status:string,reason:string,title:string,value:string,provider:string,warning:string,detail:string}
     *         Only an acknowledged COMMIT is written. A conflict or a pending log skips the post.
     *         An uncertain transaction fails and calls for review before another attempt. The detail
     *         quotes what the database refused meanwhile, whatever the result.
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
        $post_id = (int) $post_id;

        if ( $post_id <= 0 || '' === $this->meta_key() ) {
            return false;
        }

        // Cleaning can run another plugin. Keep the no-query path for empty values.
        $place = $this->where_now();
        try {
            $text = sanitize_text_field( (string) $focus_keyword );
        } catch ( \Throwable $error ) {
            return false;
        } finally {
            $this->back_to( $place );
        }
        if ( '' === $text || $place[0] !== $this->tables_now() ) {
            return false;
        }

        $result = $this->sync_operation( $post_id, function () use ( $post_id, $text ) {
            $fill = $this->fill_locked( $post_id, $text, (string) get_post_type( $post_id ) );

            if ( 'written' === $fill['status'] ) {
                $this->verify_storage( $post_id, $fill );
                $this->drop_witness();
            }

            return [ 'outcome' => $fill['status'] ];
        } );

        return 'written' === $result['outcome'];
    }

    /** The editor save keeps its historical title filters. */
    private function sync_title( $post, $pro ): string
    {
        if ( ! $post ) {
            return '';
        }

        if ( $pro ) {
            wp_cache_delete( (int) $post['ID'], 'posts' );
            if ( ! get_post( (int) $post['ID'] ) ) {
                // The row is there, locked: WordPress could not read it, and would show an empty title.
                throw new \RuntimeException( 'afkw-storage' );
            }
            $title = get_the_title( (int) $post['ID'] );
        } else {
            $title = $post['post_title'];
        }

        return $this->title_text( $title );
    }

    /**
     * A stored title with its entities read. WordPress stores "&" as "&amp;" when its author may not post HTML, or in
     * a scheduled import.
     */
    private function decoded_title( $title ): string
    {
        $title = (string) $title;
        if ( 'UTF-8' !== get_bloginfo( 'charset' ) ) {
            // PHP may not know that character set. An ASCII character is the same in all of them: "&#038;" is read, and
            // "&#8217;" is left as it is.
            return preg_replace_callback( '/&(?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i', static function ( $entity ) {
                $character = html_entity_decode( $entity[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );

                return 1 === strlen( $character ) ? $character : $entity[0];
            }, $title );
        }

        // A number of Windows, such as &#146;, stands for what a browser shows.
        return html_entity_decode( function_exists( 'convert_invalid_entities' ) ? convert_invalid_entities( $title ) : $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }

    /**
     * The words that a title shows, as sanitize_text_field() then leaves them: the SEO plugins clean the field with it.
     * A focus keyword holds no tag: those that format the title go, and those that it shows, as in "The &lt;picture&gt;
     * element", leave their words. A title that shows nothing, such as "&nbsp;", has none.
     */
    private function title_text( $title ): string
    {
        $text = (string) $title;
        if ( substr_count( $text, '<' ) * strlen( $text ) > 10000000 ) {
            // Each tag can be read to the end of the text: no title holds so many of them in so long a text.
            return '';
        }
        // A text in another character set is read byte by byte, as PCRE reads Latin-1.
        $utf8 = preg_match( '//u', $text ) ? 'u' : '';
        // WordPress writes the entity of a "<" that no ">" follows, and of each apostrophe and quote after it. In a character set
        // that PHP does not know, it would lose them all: the entity of that sign alone is written here.
        $lone = static function ( $shown ) {
            return preg_replace( '#<(?=[^<>]*(?:<|$))#', '&lt;', $shown );
        };

        if ( false !== strpos( $text, '<' ) ) {
            // A "<" that starts no tag is shown, and its entity is for decoded_title(): another one comes before its ">",
            // outside the value of an attribute, as in "If a <b and c < d, then e > f", or no name follows it.
            $text = preg_replace( [
                '#<(?=[a-z/](?:[^<>=]|=(?:\s*(?:"[^"]*"|\'[^\']*\'))?)*+<)#i',
                '#</?br\b(?:"[^"]*"|\'[^\']*\'|[^>])*+>#i',
                '#<(?![a-z/!?])#i',
            ], [ '&lt;', ' ', '&lt;' ], $text );
            $text = wp_strip_all_tags( $lone( $text ) );
        }
        if ( false !== strpos( $text, '&' ) ) {
            $text = $this->decoded_title( $text );
            $tag  = '<[\p{L}/!?][^<>]*>';
            $word = '[\p{L}\p{M}\p{N}_%]';
            $left = 20;
            do {
                // One more round for a tag inside another, as in "Map<String, List<Integer>>", but not for each of the thousands
                // that a title can hold. A space goes where two words would touch.
                $text = preg_replace(
                    [ "#(?<=$word)(?=$tag)#$utf8", "#$tag(?=$word|<)#$utf8", '#<([\p{L}/!?][^<>]*)>#' . $utf8 ],
                    [ ' ', '$0 ', '$1' ],
                    $text,
                    -1,
                    $found
                ) ?? $text;
            } while ( $found && --$left );
            // A "<" that is left is a sign. With a ">" further on, only a space after it keeps the words between them.
            $text = $lone( preg_replace( '#<\s*+(?=[^<>]*>)#' . $utf8, '< ', $text ) ?? $text );
        }
        // WordPress drops "%" and the two signs that follow, as a byte of an address. A word that holds an address, or such
        // a byte after an unaccented letter, "_" or another byte, as in "Hello%20World" or "%C3%A9", is left to it. Any
        // other "%" is that of a percentage, as in "100%acrylic", "50 %de" or "%50 indirim": a space keeps what follows it.
        $text = preg_replace_callback( '/\S+/', static function ( $word ) {
            $encoded = preg_match( '~://|(?:[a-z_]|%[0-9a-f]{2})%[0-9a-f]{2}~i', $word[0] );

            return $encoded ? $word[0] : preg_replace( '/%(?=[0-9a-f]{2})/i', '% ', $word[0] );
        }, $text );
        $text = trim( preg_replace( '/[\r\n\t ]+/', ' ', $text ) );
        // WordPress can take seconds to read thousands of signs.
        $text = $this->is_too_long( $text ) ? '' : sanitize_text_field( $text );

        return $this->is_too_long( $text ) || $this->shows_nothing( $text ) ? '' : $text;
    }

    /**
     * Whether a text holds more than 2,000 signs: it is no focus keyword, and would swell the log. In UTF-8, the first byte of each
     * sign counts; in another character set, each byte.
     */
    private function is_too_long( $text ): bool
    {
        if ( strlen( $text ) <= 2000 ) {
            return false;
        }

        // Two characters of a single-byte site can happen to form one valid UTF-8 sequence.
        return ! in_array( $this->connection_charset(), [ '', 'utf8mb4', 'utf8mb3', 'utf8' ], true )
            || ! in_array( strtolower( (string) get_bloginfo( 'charset' ) ), [ 'utf8', 'utf-8' ], true )
            || ! preg_match( '//u', $text )
            || strlen( preg_replace( '/[\x80-\xBF]+/', '', $text ) ) > 2000;
    }

    /** Whether a text holds only spaces, of any kind, and signs that are never seen. */
    private function shows_nothing( $text ): bool
    {
        return 0 === preg_match( '/[^\s\p{Z}\p{Cc}\p{Cf}]/u', $text );
    }

    /** Fill one eligible post and record the locations we actually changed. */
    private function locked_sync( $post_id, $pro ): array
    {
        $provider = $this->focus_keyword_provider_id();
        $title    = '';
        $result   = [ 'outcome' => 'missing' ];

        if ( '' !== $provider ) {
            $result = $this->sync_operation( $post_id, function () use ( $post_id, $pro, $provider, &$title ) {
                $post     = $this->lock_post( $post_id );
                $settings = $this->lock_settings( $pro );
                $title    = $this->sync_title( $post, $pro );
                $reason   = $this->sync_rule( $post, $settings, $title, $pro );

                if ( '' !== $reason ) {
                    return [ 'outcome' => $reason ];
                }

                if ( $pro && $this->post_opted_out( $post_id ) ) {
                    return [ 'outcome' => 'disabled' ];
                }

                $entries = $this->lock_log( true );
                $kept    = $entries;
                $index   = $this->log_index( $entries, $post_id, $provider );
                if ( false !== $index ) {
                    // A previous write might still own another location, even if the visible field is now empty.
                    if ( $this->entry_still_stored( $post_id, $entries[ $index ] ) ) {
                        return [ 'outcome' => 'logged' ];
                    }
                    // Its keyword is gone, for instance erased by the SEO plugin's own save of the same form:
                    // the new entry replaces this one.
                    unset( $kept[ $index ] );
                    $kept = array_values( $kept );
                }

                // The keyword and its copies, with the callbacks of WordPress and of the other plugins, then the log.
                $fill = $this->fill_locked( $post_id, $title, $post['post_type'] );
                if ( 'written' !== $fill['status'] ) {
                    return [ 'outcome' => $fill['status'] ];
                }
                $next = $this->log_with_entry( $kept, $post_id, $fill );
                $this->save_log( $next, end( $next ), true );

                // The title, the reader of the SEO plugin and the settings can run application callbacks: the last locked
                // checks come after them. A title that WordPress alone formats is not asked again: the row of the post, compared
                // below, vouches for it, and another plugin may now show the keyword in it. One that another plugin changed is:
                // it could be its mark on the posts without a keyword. WordPress also corrects its own name in a title, and looks for
                // the misspelled one below.
                if ( $title !== $this->title_text( str_replace( 'Wordpress', 'WordPress', wptexturize( $post['post_title'] ) ) ) && $title !== $this->sync_title( $post, $pro ) ) {
                    throw new \RuntimeException( 'afkw-changed' );
                }
                $this->verify_reader( $post_id, $fill );
                // The settings and the title were judged before the write. A filter of another plugin that looks for posts
                // with a keyword, or for the same keyword elsewhere, would now find this very one: only settings stored
                // since are judged. A post that they leave out loses the write, and the answer names the reason: only
                // "written" and "removed" are committed. Their own filters are the last ones: what one of them stores in
                // the settings is not judged forever.
                if ( $this->settings_changed() ) {
                    $settings = $this->lock_settings( $pro );
                    $reason   = $this->sync_rule( $post, $settings, null, $pro );
                    if ( '' !== $reason ) {
                        return [ 'outcome' => $reason ];
                    }
                    if ( $this->settings_changed() ) {
                        throw new \RuntimeException( 'afkw-changed' );
                    }
                }
                // Nothing more is asked of another plugin: what is stored is compared.
                $this->verify_rows( $post_id, $fill );
                if ( $post !== $this->lock_post( $post_id )
                    || ( $pro && $this->post_opted_out( $post_id ) ) ) {
                    throw new \RuntimeException( 'afkw-changed' );
                }
                // The log comes last: the new entry can be read there only while the transaction is open.
                $this->verify_log( $next );
                $this->drop_witness();

                return [ 'outcome' => 'written', 'value' => $fill['value'] ];
            } );
        }

        $outcome = $result['outcome'];
        $failed  = in_array( $outcome, [ 'storage', 'engine', 'uncertain', 'elsewhere' ], true );

        return [
            'status'   => 'written' === $outcome ? 'written' : ( $failed ? 'failed' : 'skipped' ),
            'reason'   => 'written' === $outcome ? '' : $outcome,
            'title'    => $title,
            'value'    => $result['value'] ?? '',
            'provider' => $provider,
            'warning'  => $result['warning'] ?? '',
            'detail'   => $result['detail'] ?? '',
        ];
    }

    /**
     * Why a post read in the transaction does not qualify for the sync.
     *
     * @param array|null  $post     Locked post row, null when the post no longer exists.
     * @param array       $settings Locked settings.
     * @param string|null $title    Sanitized title, null to leave it out.
     * @param bool        $pro      The editor save also handles non-published posts, and a setting stops it.
     * @return string '' when eligible, otherwise the reason for skipping this post.
     */
    private function sync_rule( $post, $settings, $title, $pro ): string
    {
        if ( null === $post ) {
            return 'missing';
        }

        $types = $this->selected_post_types( $settings['post_types'] ?? [] );

        if ( ! in_array( (string) $post['post_type'], $types, true ) ) {
            return 'type';
        }

        if ( ! $pro && 'publish' !== $post['post_status'] ) {
            return 'status';
        }

        if ( in_array( (int) $post['ID'], $this->excluded_posts( $settings['blacklist'] ?? '' ), true ) ) {
            return 'excluded';
        }

        // The editor save writes the title as it is displayed: WordPress formats it (curly quotes), and another plugin may give
        // one to a post whose stored title is empty, or holds thousands of signs. Otherwise it also leaves out the posts that
        // the list and Sync Now leave out, and those decide on the title as stored.
        $stored = $this->title_text( $post['post_title'] );
        if ( null !== $title && ( '' === $this->storable_value( $title, $post['post_type'] )
            || ( '' !== $stored && '' === $this->storable_value( $stored, $post['post_type'] ) ) ) ) {
            return 'title';
        }

        return $pro && ! empty( $settings['disable_auto_sync'] ) ? 'disabled' : '';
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

        return (bool) reset( $rows );
    }

    /**
     * The keyword the active provider keeps for a title, in the characters that its columns hold. AIOSEO 5 keeps at
     * most 255 of them, trimmed, and reads "0" as no keyword. Its keyphrases are JSON, which holds UTF-8 alone: on a
     * site in another character set, it can only use a title in ASCII. The others keep it in post meta, where each may
     * register its own rule for the value: SEOPress 10.5 stores "A,B" for "A, B". Rank Math reduces some titles,
     * such as "[]", to nothing.
     *
     * WordPress serializes once more a post meta value that already looks serialized, such as "N;" or
     * "i:12;", and Yoast SEO then reads no keyword. Such a title is not used where the keyword goes
     * through post meta.
     *
     * @param string    $title     Sanitized title.
     * @param string    $post_type Post type: WordPress accepts a rule for one type only.
     * @param bool|null $copied    AIOSEO: whether a copy in post meta receives the text. null: wherever AIOSEO keeps copies.
     *                             The answer to "can this title be used" is the same.
     * @return string '' when the title cannot be used as a focus keyword.
     * @throws \RuntimeException See storable_characters().
     */
    private function storable_value( $title, $post_type, $copied = null ): string
    {
        $aioseo = $this->uses_aioseo_focus_keyword_storage();

        if ( '' === $title ) {
            // A rule could give a default value to it.
            return '';
        }
        if ( $aioseo && json_decode( (string) wp_json_encode( $title ) ) !== $title ) {
            // WordPress writes "?" in the JSON for each byte that is not UTF-8.
            return '';
        }

        if ( $aioseo && $this->aioseo_has_focus_keyword_column() ) {
            // The column holds 255 characters, one for each byte when the connection is not in UTF-8. An entity counts for
            // all of its own, and is not cut: the end of the title goes until the rest fits.
            $bytes  = ! in_array( $this->connection_charset(), [ '', 'utf8mb4', 'utf8mb3', 'utf8' ], true );
            $length = 255;
            // Spaces that trim() does not know, or signs that are never seen, could take the whole place.
            $title = preg_replace( '/^[\s\p{Z}\p{Cc}\p{Cf}]+/u', '', $title ) ?? $title;
            do {
                $start = mb_substr( $title, 0, $length );
                $value = $this->storable_characters( trim( $start ), $copied );
                $over  = strlen( (string) ( $bytes ? substr( $value, 255 ) : mb_substr( $value, 255 ) ) );
                // A character gives ten at most, and leaves a space to trim.
                $length -= max( 1, intdiv( $over, 11 ) );
            } while ( $over || ( preg_match( '/&#?\w{0,32}$/D', $start ) && preg_match( '/^#?\w*;/', substr( $title, strlen( $start ) ) ) ) );
            $value = empty( $value ) ? '' : $value;
        } else {
            $value = $this->storable_characters( $title, $copied );
        }
        if ( ! $aioseo ) {
            $value = sanitize_meta( $this->meta_key(), $value, 'post', $post_type );
            // Only the emptiness is taken from Rank Math's cleaner: the title is written and logged as it is.
            if ( ! is_string( $value ) || ( 'rankmath' === $this->focus_keyword_provider_id() && '' === $this->rankmath_kept( $value ) ) ) {
                return '';
            }
        }

        // What the columns, or the rule of the SEO plugin, have made of the title: an entity counts for all of its signs.
        if ( $this->is_too_long( $value ) || $this->shows_nothing( $value ) ) {
            return '';
        }

        return maybe_serialize( $value ) !== $value && ( ! $aioseo || $this->aioseo_mirrors() ) ? '' : $value;
    }

    /**
     * The text, with an entity such as "&#x1f6b2;" for each character that one of its columns cannot hold, as WordPress
     * writes the emoji of a title. wpdb refuses a text that the tables of an old site cannot hold, unless they are in
     * latin1: the database then writes "?" in the place of what it lacks, without an error.
     *
     * @param string    $value  Text.
     * @param bool|null $copied See storable_value().
     * @return string
     * @throws \RuntimeException When the database does not answer about its columns.
     */
    private function storable_characters( $value, $copied ): string
    {
        global $wpdb;
        static $held = [];

        // WordPress knows the columns since its version 4.2.
        if ( 1 !== preg_match( '/[^\x{0}-\x{7F}]/u', $value ) || ! method_exists( $wpdb, 'get_col_charset' ) ) {
            return $value;
        }

        $entity = static function ( $character ) {
            $bytes = unpack( 'C*', $character[0] );
            $code  = array_shift( $bytes ) & ( 0x7F >> strlen( $character[0] ) );
            foreach ( $bytes as $byte ) {
                $code = ( $code << 6 ) | ( $byte & 0x3F );
            }

            return sprintf( '&#x%x;', $code );
        };
        $connection = $this->connection_charset();
        // The columns that receive the text itself: the log, the column of AIOSEO 5, and the metadata, for the other plugins
        // or for a copy of that column, unless all of them belong to a translator already. The keyphrases of AIOSEO are
        // JSON, which spells such a character out.
        // With each column, the number of its row, to ask about the set alone: for a column whose width is in bytes,
        // WordPress would only count them.
        $aioseo  = $this->uses_aioseo_focus_keyword_storage();
        $columns = [ [ $wpdb->options, 'option_value', 'option_id' ] ];
        if ( ! $aioseo || ( $copied ?? $this->aioseo_mirrors() ) ) {
            $columns[] = [ $wpdb->postmeta, 'meta_value', 'meta_id' ];
        }
        if ( $aioseo && $this->aioseo_has_focus_keyword_column() ) {
            $columns[] = [ $wpdb->prefix . 'aioseo_posts', 'focus_keyword', 'id' ];
        }

        foreach ( $columns as list( $table, $name, $number ) ) {
            $charset = $wpdb->get_col_charset( $table, $name );
            if ( is_wp_error( $charset ) ) {
                throw new \RuntimeException( 'afkw-storage' );
            }
            if ( array_intersect( [ $connection, $charset ], [ 'utf8', 'utf8mb3' ] ) ) {
                // The one does not bring a character of four bytes, the other does not hold it.
                $value = preg_replace_callback( '/[\x{10000}-\x{10FFFF}]/u', $entity, $value );
            }
            if ( 'latin1' === $charset && 'latin1' !== $connection ) {
                // WordPress never checks it. It has the characters of Windows-1252 alone.
                $value = preg_replace_callback(
                    '/[^\x{0}-\x{7F}\x{81}\x{8D}\x{8F}\x{90}\x{9D}\x{A0}-\x{FF}\x{152}\x{153}\x{160}\x{161}\x{178}\x{17D}\x{17E}\x{192}\x{2C6}\x{2DC}'
                    . '\x{2013}\x{2014}\x{2018}-\x{201A}\x{201C}-\x{201E}\x{2020}-\x{2022}\x{2026}\x{2030}\x{2039}\x{203A}\x{20AC}\x{2122}]/u',
                    $entity,
                    $value
                );
            } elseif ( $charset && ! in_array( $charset, [ 'utf8mb4', 'utf8', 'utf8mb3', 'latin1' ], true ) ) {
                // WordPress has the database convert the text, to the set of this column. A column without a set holds any byte.
                $sets = $connection . '>' . $charset;
                $set  = static function ( $known, $asked, $of ) use ( $table, $number, $charset ) {
                    return $asked === $table && $of === $number ? $charset : $known;
                };
                add_filter( 'pre_get_col_charset', $set, PHP_INT_MAX, 3 );
                try {
                    $value = preg_replace_callback( '/[^\x{0}-\x{7F}]/u', static function ( $character ) use ( $wpdb, $table, $number, $sets, $entity, &$held ) {
                        $answer = $held[ $sets ][ $character[0] ] ?? $wpdb->strip_invalid_text_for_column( $table, $number, $character[0] );
                        if ( is_wp_error( $answer ) ) {
                            throw new \RuntimeException( 'afkw-storage' );
                        }
                        $held[ $sets ][ $character[0] ] = $answer;

                        return $answer === $character[0] ? $answer : $entity( $character );
                    }, $value );
                } finally {
                    remove_filter( 'pre_get_col_charset', $set, PHP_INT_MAX );
                }
            }
        }

        return $value;
    }

    /**
     * The character set of the connection, which a site may leave to its server. The bytes of a text go as they are to a
     * column of the same set.
     */
    private function connection_charset(): string
    {
        global $wpdb;

        try {
            return strtolower( (string) $wpdb->charset ?: (string) $wpdb->dbh->character_set_name() );
        } catch ( \Throwable $error ) {
            // A layer that replaces wpdb may keep its connections elsewhere. An entity suits any of them.
            return '';
        }
    }

    /**
     * What Rank Math's own cleaner keeps of a keyword, as its editor does when it loads or saves one.
     *
     * @param string $value Keyword.
     * @return string The cleaned keyword; the value itself when the cleaner is absent or fails.
     */
    private function rankmath_kept( $value ): string
    {
        try {
            $kept = \RankMath\Rest\Sanitize::sanitize_focus_keyword( $value );
        } catch ( \Throwable $error ) {
            // An older Rank Math has no such class.
            return $value;
        }

        return is_string( $kept ) ? $kept : $value;
    }

    /**
     * Fills the focus keyword of a locked post while the provider shows none.
     *
     * @param int    $post_id   Post ID.
     * @param string $title     Sanitized title.
     * @param string $post_type Its type.
     * @return array status is written, present or conflict; value, and meta_id/meta_created or row_id, describe
     *               the write, and rows what the storage must hold before the commit.
     * @throws \RuntimeException When the storage could not be read or written.
     */
    private function fill_locked( $post_id, $title, $post_type ): array
    {
        return $this->uses_aioseo_focus_keyword_storage()
            ? $this->aioseo_fill_locked( $post_id, $title, $post_type )
            : $this->meta_fill_locked( $post_id, $this->meta_key(), $this->value_to_write( $title, $post_type ) );
    }

    /** The keyword to write: see storable_value(). A title that leaves nothing is not written. */
    private function value_to_write( $title, $post_type, $copied = null ): string
    {
        $value = $this->storable_value( $title, $post_type, $copied );
        if ( '' === $value ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return $value;
    }

    /**
     * Only the active provider can confirm a removal. Older clients may omit the provider
     * only for a single, unambiguous entry. The page also gives the reference of the entry that it shows: when it is not that of
     * the log, the page is older than the entry, or than this version of the plugin, and has to be reloaded.
     */
    public function remove_logged_keyword( $post_id, $provider = '', $reference = '' ): array
    {
        $post_id = (int) $post_id;

        $result = $this->sync_operation( $post_id, function () use ( $post_id, $provider, $reference ) {
            $entries = $this->lock_log();
            $index   = $this->log_index( $entries, $post_id, $provider );

            if ( false === $index || ( '' !== $reference && $reference !== $this->log_reference( $entries[ $index ] ) ) ) {
                return [ 'outcome' => 'missing' ];
            }

            $entry  = $entries[ $index ];
            $source = $entry['provider'] ?? '';
            if ( $source !== $this->focus_keyword_provider_id() || '' === ( $entry['value'] ?? '' ) ) {
                return [ 'outcome' => 'kept' ];
            }

            $check = 'aioseo' === $source
                ? $this->aioseo_clear_locked( $post_id, $entry )
                : $this->meta_clear_locked( $post_id, $this->meta_key(), $entry );
            if ( ! $check ) {
                // The post was deleted, and its keyword with it: its entry is all that is left to remove.
                $this->add_witness();
            }

            $next = $entries;
            unset( $next[ $index ] );
            $next = array_values( $next );
            $this->save_log( $next, $entry, false );
            if ( $check ) {
                $this->verify_storage( $post_id, $check );
            } elseif ( 'aioseo' === $source ) {
                // An absent row stays unlocked. A callback of the log can have restored a row or a translated copy.
                $mirrors = $this->aioseo_has_focus_keyword_column() || isset( $entry['aioseo_places']['mirror'] );
                $this->verify_rows( $post_id, [ 'rows' => [], 'mirrors' => $mirrors ? [] : null ] );
            }
            $this->verify_log( $next );
            $this->drop_witness();

            return [ 'outcome' => 'removed', 'entry' => $entry, 'visible' => $check['value'] ?? '' ];
        } );

        if ( in_array( $result['outcome'], [ 'storage', 'elsewhere' ], true ) ) {
            $result['outcome'] = 'failed';
        }
        return $result + [ 'entry' => null ];
    }

    /**
     * The storage engine of the tables a transaction can lock, and the type of the focus_keyword column of the
     * AIOSEO table (AIOSEO 5), read once per site.
     *
     * @return array<string, string>|null Lowercase table name => lowercase engine, and focus_keyword => type; what
     *         does not exist is absent. null when the schema could not be read.
     */
    private function table_engines(): ?array
    {
        global $wpdb;

        $this->refresh_table_context();
        if ( null === $this->afkw_engines ) {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s, %s, %s)
                UNION ALL SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'focus_keyword'",
                $wpdb->posts,
                $wpdb->postmeta,
                $wpdb->options,
                $wpdb->prefix . 'aioseo_posts',
                $wpdb->prefix . 'aioseo_posts'
            ), ARRAY_A );

            if ( '' !== $wpdb->last_error ) {
                return null;
            }

            $engines = [];

            foreach ( $rows as $row ) {
                $engines[ strtolower( (string) $row['name'] ) ] = strtolower( (string) $row['engine'] );
            }

            $this->afkw_engines = $engines;
        }

        return $this->afkw_engines;
    }

    /**
     * Checks that every table gives row locks and transactions (InnoDB), then selects READ COMMITTED for the next
     * transaction.
     * Inside a transaction someone else opened, MySQL and MariaDB refuse SET TRANSACTION (error
     * 1568): that transaction is never committed by this one.
     *
     * @return string Empty when safe to start. Otherwise engine or storage.
     */
    private function prepare_sync_transaction(): string
    {
        global $wpdb;

        $engines = $this->table_engines();
        if ( null === $engines ) {
            return 'storage';
        }

        $this->require_site();
        foreach ( [ $wpdb->posts, $wpdb->postmeta, $wpdb->options ] as $table ) {
            if ( 'innodb' !== ( $engines[ strtolower( $table ) ] ?? '' ) ) {
                return 'engine';
            }
        }

        // When AIOSEO has no table, the first read of its rows fails and names it.
        if ( $this->uses_aioseo_focus_keyword_storage()
            && 'innodb' !== ( $engines[ strtolower( $wpdb->prefix . 'aioseo_posts' ) ] ?? 'innodb' ) ) {
            return 'engine';
        }

        return false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' ) ? 'storage' : '';
    }

    /**
     * Runs one operation in a transaction, and a second time when another request has saved the first AIOSEO
     * row of the post meanwhile: the first attempt is undone, the second one finds that row and locks it
     * before it decides. A row that is no longer there was most likely the work of a callback, undone with the
     * first attempt: the keyword does not take its place, and the second attempt is the last one. A hook fired by
     * the writes of an operation does not start another one.
     */
    private function sync_operation( $post_id, callable $operation ): array
    {
        if ( $this->afkw_busy ) {
            return [ 'outcome' => 'busy' ];
        }

        $this->afkw_busy    = true;
        $this->afkw_place   = $this->where_now();
        $this->afkw_refused = [];
        $this->afkw_again   = false;
        try {
            $result = $this->sync_transaction( $post_id, $operation );
            if ( 'raced' === $result['outcome'] ) {
                $this->afkw_again = true;
                $result           = $this->sync_transaction( $post_id, $operation );
            }
        } finally {
            // The request goes on where it was, wherever a callback of another plugin has left it.
            $this->back_to( $this->afkw_place );
            $this->afkw_busy = false;
        }

        return $result;
    }

    /**
     * Only a confirmed write/removal commits. There is no write retry, and a cancelled transaction writes nothing
     * more: see the witness above.
     *
     * The answer does not rest on the word of COMMIT alone when the database refused something on the way: a
     * callback can have met a deadlock and kept quiet, and COMMIT then confirms an empty transaction. The log,
     * read again, tells whether the change was stored.
     */
    private function sync_transaction( $post_id, callable $operation ): array
    {
        global $wpdb, $EZSQL_ERROR;

        $this->afkw_noted    = count( (array) $EZSQL_ERROR );
        $this->afkw_survived = [];
        $this->afkw_witness  = '';
        $this->afkw_alone    = false;
        $this->afkw_logged   = null;
        $this->back_to( $this->afkw_place );
        try {
            $refusal = $this->prepare_sync_transaction();
        } catch ( \Throwable $error ) {
            $refusal = $this->stopped_by( $error );
        }
        if ( '' !== $refusal ) {
            // No START attempted. In particular, never roll back a caller's transaction.
            return [ 'outcome' => $refusal, 'detail' => $this->database_error( [ (string) $wpdb->last_error ] ) ];
        }

        $sent = false;
        $done = false;
        // After the preparation: a reconnection of an idle connection before START costs nothing.
        $this->afkw_link = $this->sync_link();
        try {
            if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
                throw new \RuntimeException( 'afkw-storage' );
            }
            if ( ! $this->same_link() ) {
                // START ran on a new session, without READ COMMITTED. That transaction, still empty, is the one to end.
                $this->afkw_link = $this->sync_link();
                throw new \RuntimeException( 'afkw-storage' );
            }

            if ( ! $this->mark_transaction() ) {
                throw new \RuntimeException( 'afkw-storage' );
            }
            $result = $operation();
            // What it decided could rest on the answers of another site.
            $this->require_site();
            if ( in_array( $result['outcome'], [ 'written', 'removed' ], true ) ) {
                $this->require_transaction();
                $sent = true;
                $done = false !== $wpdb->query( 'COMMIT' );
            }
        } catch ( \Throwable $error ) {
            // One that comes with the COMMIT leaves the question open.
            $result = $sent ? $result : [ 'outcome' => $this->stopped_by( $error ) ];
        }

        $refused = $wpdb->last_error;
        if ( ! $done || ! $this->same_link() || $this->refusals() ) {
            try {
                $outcome = $this->transaction_outcome( $result['outcome'], $sent, $done );
            } catch ( \Throwable $error ) {
                $outcome = 'uncertain';
            }
            $result = $outcome === $result['outcome'] ? $result : [ 'outcome' => $outcome ];
        }
        $ends  = [ $refused, (string) $wpdb->last_error ];
        $noted = count( $this->refusals() );
        if ( ! $this->drop_sync_caches( $post_id ) ) {
            $result['warning'] = 'cache';
        }
        // A site can keep its object cache in the database, which may refuse to forget what it holds.
        $result['detail'] = $this->database_error( array_merge( $ends, array_slice( $this->refusals(), max( $noted, count( $this->refusals() ) - 1 ) ) ) );
        return $result;
    }

    /** Why the operation stopped, as its answer names it. Whatever else a callback throws is a failure of the storage. */
    private function stopped_by( \Throwable $error ): string
    {
        return [ 'afkw-changed' => 'changed', 'afkw-raced' => 'raced', 'afkw-elsewhere' => 'elsewhere' ][ $error->getMessage() ] ?? 'storage';
    }

    /**
     * What became of a transaction that did not simply end with its COMMIT: it is ended here when that remains to
     * be done.
     *
     * @param string $outcome What the operation decided, or the reason it stopped for.
     * @param bool   $sent    Whether COMMIT was sent.
     * @param bool   $done    Whether the database acknowledged it.
     * @return string The outcome when it stands; storage when nothing was stored; uncertain when nobody can tell.
     */
    private function transaction_outcome( $outcome, $sent, $done ): string
    {
        if ( ! $sent && 'storage' !== $outcome ) {
            // Which refusals did the transaction survive? After any other, what the operation decided rests on nothing.
            $this->transaction_lost();
        }

        if ( $done ? ! $this->same_link() : ! $this->rollback_sync_transaction() ) {
            // Neither a COMMIT without an answer nor what a lost session kept can be disproved. A witness that a callback
            // had committed on its way is removed all the same, on the connection that wpdb has now, if it has one.
            $this->witness_outlived();

            return 'uncertain';
        }

        $outlived = $this->witness_outlived();

        // Without a log entry to look for, the acknowledgement of COMMIT is all there is, unless the database refused
        // something else while COMMIT was on its way.
        $stored = $done && null === $this->afkw_logged && ! $this->new_refusals() ? true : $this->log_shows_change();
        if ( $sent && $stored ) {
            return $outcome;
        }
        if ( $outlived || $stored || ( $sent && null === $stored ) ) {
            // A callback has committed on its way, or nothing tells what became of a refused COMMIT.
            return 'uncertain';
        }

        // The last refusal may come from a callback of the ROLLBACK itself.
        return $sent || $this->new_refusals() ? 'storage' : $outcome;
    }

    /**
     * The connection wpdb uses now, read without a statement: its handle and the thread ID of the session,
     * which mysqli exposes. wpdb replaces the handle when it reconnects. A layer that keeps several connections
     * changes handle by design (HyperDB, LudicrousDB: dbhs): it always gives the same answer here.
     */
    private function sync_link(): array
    {
        global $wpdb;

        try {
            $handle = isset( $wpdb->dbhs ) ? null : ( $wpdb->dbh ?? null );

            return [ $handle, $handle->thread_id ?? null ];
        } catch ( \Throwable $error ) {
            // Reading the thread of a closed handle throws.
            return [];
        }
    }

    /** Whether wpdb still uses the connection that opened the transaction, as far as it can be known. */
    private function same_link(): bool
    {
        return $this->afkw_link === $this->sync_link();
    }

    /** Marks the transaction. The server drops the mark with it, whatever ends it. */
    private function mark_transaction(): bool
    {
        global $wpdb;

        return false !== $wpdb->query( 'SAVEPOINT afkw_sync' );
    }

    /** Whether the transaction that took the locks is still open. Only the server knows. */
    private function still_open(): bool
    {
        global $wpdb;

        $open       = false;
        $suppressed = $wpdb->suppress_errors( true );
        try {
            // A new session accepts the new mark, and keeps none: it has no transaction.
            $open = false !== $wpdb->query( 'RELEASE SAVEPOINT afkw_sync' ) && $this->mark_transaction() && $this->same_link();
        } catch ( \Throwable $error ) {
            // A callback of that statement failed: nothing more is written.
        }
        $wpdb->suppress_errors( $suppressed );
        // A "no" is an answer, not an error to show: see refusals().
        $wpdb->last_error = '';

        return $open;
    }

    /** The refusals after which nobody has asked yet whether the transaction is still open. */
    private function new_refusals(): array
    {
        return array_diff( $this->refusals(), $this->afkw_survived );
    }

    /**
     * Whether the transaction is over. The server is asked only on a new connection, or after a refusal that this
     * transaction has not survived before: most of those that a callback ignores are harmless, and a plugin that
     * writes to a table that is gone meets the same one at every statement.
     */
    private function transaction_lost(): bool
    {
        $refusals = $this->new_refusals();
        if ( ! $refusals && $this->same_link() ) {
            return false;
        }

        if ( ! $this->still_open() ) {
            return true;
        }
        $this->afkw_survived = array_merge( $this->afkw_survived, $refusals );

        return false;
    }

    /**
     * The site of the request, and the names that WordPress gives to its tables now. Off a network, any code can change the number
     * that WordPress keeps of the site: nothing depends on it.
     */
    private function tables_now(): array
    {
        global $wpdb;

        return [ is_multisite() ? get_current_blog_id() : 0, $wpdb->prefix, $wpdb->posts, $wpdb->postmeta, $wpdb->options ];
    }

    /** Where the request is: its tables, and the sites of the network that led there, the one of the request last. */
    private function where_now(): array
    {
        return [ $this->tables_now(), array_map( 'intval', array_merge( (array) ( $GLOBALS['_wp_switched_stack'] ?? [] ), [ get_current_blog_id() ] ) ) ];
    }

    /**
     * Brings the request back to where it was, when a callback of another plugin has left it on another site of the network: the
     * switches that it has left are undone, those that it has undone in excess are made again.
     *
     * @param array $place See where_now().
     */
    private function back_to( $place ): void
    {
        if ( ! is_multisite() ) {
            return;
        }

        $move = static function ( $call, ...$site ) {
            try {
                $call( ...$site );
            } catch ( \Throwable $error ) {
                // WordPress has changed site before its own callbacks hear of it.
                return;
            }
        };
        $left = count( $this->where_now()[1] );
        do {
            $path = $this->where_now()[1];
            $away = array_slice( $place[1], 0, count( $path ) ) !== $path;
            if ( $away ) {
                $move( 'restore_current_blog' );
            }
        } while ( $away && --$left > 0 );
        foreach ( array_slice( $place[1], count( $this->where_now()[1] ) ) as $site ) {
            $move( 'switch_to_blog', $site );
        }
        $site = end( $place[1] );
        if ( $site !== get_current_blog_id() ) {
            // Some plugins empty the list of the switches once they are back.
            $move( 'switch_to_blog', $site );
        }
    }

    /**
     * Stops the operation when a callback has left the request on another site of the network, or has changed the tables of
     * WordPress: the next statement would go there, and what WordPress has answered since says nothing of this post. Asked
     * right before each statement is written, or each question to WordPress, as any hook may be the one.
     */
    private function require_site()
    {
        if ( $this->afkw_place[0] !== $this->tables_now() ) {
            throw new \RuntimeException( 'afkw-elsewhere' );
        }
    }

    /** Stops the operation before a statement that would lock or write once the transaction is over, or on another site. */
    private function require_transaction()
    {
        if ( $this->transaction_lost() ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
        // The question to the server is a statement too, with its own callbacks.
        $this->require_site();
    }

    /** Stops the operation unless its statement changed exactly one row: refused, or one of its conditions no longer holds. */
    private function require_change( $changed )
    {
        if ( 1 !== $changed ) {
            // Only the server knows which: without the transaction, the witness is gone, or the locks are.
            throw new \RuntimeException( 0 === $changed && $this->same_link() && $this->still_open() ? 'afkw-changed' : 'afkw-storage' );
        }
    }

    /**
     * Adds the witness, before the first statement that changes a stored value, and has the server confirm that it
     * belongs to the transaction that took the locks. Nobody else knows its name, and no page loads it. It holds the
     * number of its session: once a callback has committed on its way, any session can see it, also the one that wpdb
     * opens after a lost connection to send the statement again.
     *
     * @return void
     * @throws \RuntimeException When it could not be added to that transaction.
     */
    private function add_witness()
    {
        $this->require_transaction();
        $this->afkw_witness = 'afkw_sync_' . bin2hex( random_bytes( 12 ) );
        if ( 1 !== $this->add_option_row( $this->afkw_witness, '' ) || ! $this->still_open() ) {
            // The transaction had just ended: that row may have been stored on its own, and nothing of the post was.
            $this->afkw_alone = true;
            $this->remove_witness();
            throw new \RuntimeException( 'afkw-storage' );
        }
    }

    /**
     * Adds a row to the options, unless a row has that name: the witness of a transaction, under a name of its own, or
     * the first log of a site, which another request may be claiming at the same moment. No page loads either. In the
     * place of an empty value, the server puts the number of the session that adds the row.
     *
     * @return int|bool The answer of wpdb::query(): 1 for a new row, 0 when the name was taken.
     */
    private function add_option_row( $name, $value )
    {
        global $wpdb;

        return $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, COALESCE( NULLIF( %s, '' ), CONNECTION_ID() ), %s) ON DUPLICATE KEY UPDATE option_name = option_name",
            $name,
            $value,
            'no'
        ) );
    }

    /** Removes the witness by its name, from the table where it was added. */
    private function remove_witness()
    {
        global $wpdb;

        $this->back_to( $this->afkw_place );
        $this->require_site();

        return $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $this->afkw_witness ) );
    }

    /**
     * Removes the witness, after everything else and right before the COMMIT. It is found only if what was written
     * after it is there too.
     */
    private function drop_witness()
    {
        $this->require_site();
        if ( 1 !== $this->remove_witness() ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
        // Whatever becomes of the COMMIT, it is gone: with the transaction, or by this statement.
        $this->afkw_witness = '';
    }

    /**
     * Whether the witness is still there after the end of the transaction, where nothing tells: a callback has then
     * committed on its way, with a statement of its own or one that commits by itself (CREATE TABLE), and what this
     * plugin had written before went with it. The witness is removed at last.
     */
    private function witness_outlived(): bool
    {
        if ( '' === $this->afkw_witness ) {
            return false;
        }

        try {
            $found = null !== $this->stored_option( $this->afkw_witness );
            if ( $found ) {
                $this->remove_witness();
            }
        } catch ( \RuntimeException $error ) {
            // Nobody can tell that it is gone.
            $found = true;
        }

        return $found && ! $this->afkw_alone;
    }

    /**
     * An option as the table holds it, once the transaction is over: neither a copy that WordPress keeps nor a filter of another
     * plugin answers for it. It is a plain read, which waits for nobody.
     *
     * @return string|null null when it does not exist.
     * @throws \RuntimeException When the read failed, or cannot go to the table of the site.
     */
    private function stored_option( $name ): ?string
    {
        global $wpdb;

        $this->back_to( $this->afkw_place );
        $this->require_site();
        $value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return $value;
    }

    /**
     * How many hooks are running, one inside the other. The call stack tells, not the list of WordPress
     * ($wp_current_filter): that one keeps a hook that an exception has left, when another plugin survives it.
     */
    private function hook_depth(): int
    {
        return $this->hooks_among( ( new \Exception() )->getTrace() );
    }

    /** How many hooks of WordPress the calls of a stack, or of a part of one, go through. */
    private function hooks_among( array $calls ): int
    {
        $hooks = [ 'do_action', 'do_action_ref_array', 'apply_filters', 'apply_filters_ref_array' ];

        return count( array_filter( $calls, static function ( $call ) use ( $hooks ) {
            return ! isset( $call['class'] ) && in_array( $call['function'], $hooks, true );
        } ) );
    }

    /**
     * A statement without its comments and its texts: what is left names the tables where it goes. Another plugin may have put a
     * comment anywhere, with an apostrophe in it, and a log or an object cache kept in the database quotes whole statements. The
     * server runs a comment that begins with an exclamation mark, or with "M!" on MariaDB: that one stays, as does a name between
     * backticks, whatever it holds. A statement that is too much for the regular expression is cut at its first text.
     */
    private function without_texts( $sql ): string
    {
        $sql = (string) $sql;

        return preg_replace( '#(`[^`]*+`)|/\*(?!M?!).*?\*/|(?:--(?![^\s[:cntrl:]])|\#)[^\n]*|\'(?:[^\'\\\\]++|\\\\.)*+\'|"(?:[^"\\\\]++|\\\\.)*+"#s', '$1 ', $sql )
            ?? substr( $sql, 0, strcspn( $sql, '\'"' ) );
    }

    /**
     * Whether a statement may write to one of the tables in the pattern. WordPress metadata writes have a known shape.
     * Reading the AIOSEO model also runs other plugins' queries, whose SELECT sources can include the same table.
     *
     * @param string $sql   The statement.
     * @param string $table The table, as a pattern.
     * @param bool   $model Whether the statement comes from a read of the AIOSEO model.
     */
    private function writes_to( $sql, $table, $model = false ): bool
    {
        $sql = $this->without_texts( $sql );
        if ( preg_match( '/^[\s(]*(?:SELECT|SHOW|DESC|EXPLAIN)/i', $sql ) ) {
            return false;
        }
        if ( $model ) {
            // Leave the target after a WITH clause in place. In INSERT ... SELECT only the first part names the target.
            $sql = preg_replace( '/\(\s*(?:SELECT|WITH)\b(?:[^()]++|(\((?:[^()]++|(?1))*+\)))*+\)/i', ' ', $sql ) ?? $sql;
            $sql = preg_split( '/\b(?:SELECT|LIKE)\b/i', $sql, 2 )[0];
        }

        return 1 === preg_match( "/\b(?:$table)\b/", $sql );
    }

    /**
     * What WordPress has noted of the statements refused since the transaction started, those of the callbacks
     * included, and whether or not they were shown.
     *
     * @param string $table Only the statements that hold this name outside of their texts, '' for all.
     * @return string[]
     */
    private function refusals( $table = '' ): array
    {
        global $EZSQL_ERROR;

        $refusals = [];
        foreach ( array_slice( (array) $EZSQL_ERROR, $this->afkw_noted ) as $noted ) {
            $message = (string) ( $noted['error_str'] ?? '' );
            $query   = (string) ( $noted['query'] ?? '' );
            // The answers of the server to the plugin are not among them: "SAVEPOINT afkw_sync does not exist" to
            // still_open(), and its refusal of a new row whose conditions no longer hold, which names the witness.
            $answer = false !== strpos( $message, 'SAVEPOINT afkw_sync' )
                || ( '' !== $this->afkw_no && $message === $this->afkw_no && false !== strpos( $query, 'afkw_sync_' ) );
            $about = '' === $table || false !== strpos( $this->without_texts( $query ), $table );
            if ( ! $answer && $about ) {
                $refusals[] = $message;
            }
        }

        return $refusals;
    }

    /**
     * What the database refused since the operation started, in order, for the administrator who reads the message.
     *
     * @param string[] $ends What stopped the operation, as wpdb held it before the ROLLBACK: a statement that wpdb itself
     *                       refuses to send, for text the table cannot hold, leaves no other trace. Then what the end of
     *                       the transaction met in its turn, and what the caches met. They come last in the message, in
     *                       that order, even when the database had said the same before.
     */
    private function database_error( $ends ): string
    {
        $refused = array_unique( array_filter( array_merge( $this->afkw_refused, $this->refusals() ), 'strlen' ) );
        $ends    = array_filter( array_unique( $ends ), 'strlen' );
        $this->afkw_refused = array_merge( array_values( array_diff( $refused, $ends ) ), array_values( $ends ) );
        $messages = array_values( array_map( static function ( $message ) {
            $message = trim( wp_strip_all_tags( $message, true ) );

            // WordPress provides mb_substr() when PHP does not.
            return strlen( $message ) <= 300 ? $message : mb_substr( $message, 0, 300 ) . '...';
        }, $this->afkw_refused ) );
        $hidden   = count( $messages ) - 3 - max( 1, count( $ends ) );
        if ( $hidden > 0 ) {
            // The first ones tell where it began, the last ones what stopped the operation.
            array_splice( $messages, 3, $hidden, "... ($hidden)" );
        }

        return implode( ' / ', $messages );
    }

    /**
     * Ends the transaction on the session that opened it. On a refused ROLLBACK, discard the connection
     * rather than reuse tentative data.
     *
     * @return bool Whether the database confirmed it on that session.
     */
    private function rollback_sync_transaction(): bool
    {
        global $wpdb;

        try {
            $done = $this->same_link() && false !== $wpdb->query( 'ROLLBACK' );
        } catch ( \Throwable $error ) {
            // The transaction may still be open. Do not let a later operation commit it.
            $done = false;
        }

        if ( ! $this->same_link() ) {
            // The server ended the transaction with its session: a new one has nothing of it to undo or discard.
            return false;
        }

        if ( ! $done ) {
            // wpdb sends nothing from now on, and would answer with the rows it still holds.
            $wpdb->last_result = [];
            try {
                $wpdb->close();
            } catch ( \Throwable $error ) {
                // The caller receives "uncertain" even when the driver cannot disconnect.
            }
        }

        return $done;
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
            $this->back_to( $this->afkw_place );
            try {
                $this->require_site();
                wp_cache_delete( $key[0], $key[1] );
            } catch ( \Throwable $error ) {
                $ok = false;
            }
        }

        try {
            $this->back_to( $this->afkw_place );
            $this->require_site();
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

        $this->require_transaction();
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT ID, post_title, post_status, post_type FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE",
            $post_id
        ), ARRAY_A );

        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return $row;
    }

    /**
     * An option row, locked until the end of the transaction. READ COMMITTED does not lock a
     * missing option. Read all state again before commit, including the log.
     *
     * @param string $name Option name.
     * @return mixed null when it does not exist.
     * @throws \RuntimeException When the read failed.
     */
    private function lock_option( $name )
    {
        global $wpdb;

        $this->require_transaction();
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT option_value, CONCAT_WS( '-', LENGTH( option_value ), CRC32( option_value ) ) AS mark FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE",
            $name
        ), ARRAY_A );

        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
        // For the statement that will write it: see save_log().
        $this->afkw_marks[ $name ] = (string) ( $row['mark'] ?? '' );

        return null === $row ? null : maybe_unserialize( $row['option_value'] );
    }

    /**
     * The settings that the page shows, read with a lock. They are not what is stored when that is no list, or nothing, when
     * another plugin answers for this option, or when WordPress holds an old copy of it: they are then read again without
     * that copy. The filters of other plugins run meanwhile.
     *
     * @return array
     * @throws \RuntimeException When the read failed.
     */
    private function lock_settings( $automatic ): array
    {
        $name   = 'afkw_auto-focus-keyword-for-seo';
        $stored = $this->lock_option( $name );
        $this->require_site();
        $settings = Option::all( $automatic );

        if ( $stored !== $settings ) {
            $this->forget_option( $name );
            // Never in the cache of another site.
            $this->require_site();
            if ( null !== $stored ) {
                // WordPress looks here when the option is not among those that it loads with every page, or when the
                // database refuses to give them: it would take a refusal for an option that does not exist.
                wp_cache_set( $name, maybe_serialize( $stored ), 'options' );
            }
            $settings = Option::all( $automatic );
            // A persistent cache would keep that copy if the request died here, and even once the option is removed.
            wp_cache_delete( $name, 'options' );
        }

        return $settings;
    }

    /**
     * Whether the row of the settings is no longer the one that lock_settings() read. It has been locked since: a callback of
     * this request can have changed it, somebody who saved the first settings of the site, or anybody once a callback has
     * committed on its way. Their filters do not run.
     */
    private function settings_changed(): bool
    {
        $name = 'afkw_auto-focus-keyword-for-seo';
        $mark = $this->afkw_marks[ $name ];
        $this->lock_option( $name );

        return $mark !== $this->afkw_marks[ $name ];
    }

    /** WordPress answers for an option from the copies that it holds, until they are dropped. */
    private function forget_option( $name ): void
    {
        foreach ( [ 'alloptions', 'notoptions', $name ] as $key ) {
            wp_cache_delete( $key, 'options' );
        }
    }

    /* ---------------------------------------------------------------------------------------------
     * Post meta providers: Yoast SEO, Rank Math, SEOPress.
     * ------------------------------------------------------------------------------------------- */

    /**
     * The rows of a meta key of a post, by ascending meta ID (WordPress reads the first one), locked
     * until the end of the transaction. The key is compared byte for byte: a key that differs only by
     * case is another key for WordPress.
     *
     * The key is compared as bytes only, which no index serves: the read goes through the rows of the
     * post. With the key as an indexed condition too, MariaDB and MySQL can read the index on meta_key
     * (row ID filter, index merge), and a locking read then keeps the rows of that key locked for every
     * post until the transaction ends.
     *
     * @param int    $post_id  Post ID.
     * @param string $meta_key Meta key.
     * @return array<int, string|null> Raw values keyed by their immutable meta IDs, in reader order.
     * @throws \RuntimeException When the read failed.
     */
    private function meta_rows_locked( $post_id, $meta_key ): array
    {
        global $wpdb;

        $this->require_transaction();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT meta_id, meta_value FROM {$wpdb->postmeta}
            WHERE post_id = %d AND CAST( meta_key AS BINARY ) = CAST( %s AS BINARY )
            ORDER BY meta_id ASC FOR UPDATE",
            $post_id,
            $meta_key
        ), ARRAY_A );

        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return array_column( $rows, 'meta_value', 'meta_id' );
    }

    /** Adds the first row of a key to a post, as long as nobody has given it one. */
    private function add_meta( $post_id, $meta_key, $value ): int
    {
        global $wpdb;

        $this->require_site();

        return $this->write_meta( static function () use ( $post_id, $meta_key, $value ) {
            return add_post_meta( $post_id, $meta_key, wp_slash( $value ) );
        }, $wpdb->prepare(
            "NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS other WHERE other.post_id = %d AND CAST( other.meta_key AS BINARY ) = CAST( %s AS BINARY ) )",
            $post_id,
            $meta_key
        ), 'added_post_meta' );
    }

    /**
     * Gives a stored row another value, as long as it is the one that was read. It keeps its key: without it, WordPress takes
     * the one of the row that it reads after its filter, on the site of the network where a callback has left the request.
     */
    private function change_meta( $post_id, $meta_key, $meta_id, $stored, $value )
    {
        $this->write_meta( static function () use ( $meta_key, $meta_id, $value ) {
            return update_metadata_by_mid( 'post', $meta_id, $value, $meta_key );
        }, $this->still_holds( $post_id, $meta_key, $stored ) );
    }

    /** Removes a stored row, as long as it is the one that was read. */
    private function remove_meta( $post_id, $meta_key, $meta_id, $stored )
    {
        $this->write_meta( static function () use ( $meta_id ) {
            return delete_metadata_by_mid( 'post', $meta_id );
        }, $this->still_holds( $post_id, $meta_key, $stored ), 'deleted_post_meta', $meta_id );
    }

    /**
     * What a row must still be, beside its ID: the row of that key of that post, with the value that was read. A plugin can
     * give the row of another key its own name, with update_metadata_by_mid(), and leave its value. The bytes are compared
     * in one character set: an old site may have kept latin1 for the table. NULL is ''.
     */
    private function still_holds( $post_id, $meta_key, $stored ): string
    {
        global $wpdb;

        return $wpdb->prepare(
            "post_id = %d AND CAST( meta_key AS BINARY ) = CAST( %s AS BINARY ) AND CAST( CONVERT( COALESCE( meta_value, '' ) USING utf8mb4 ) AS BINARY ) = CAST( CONVERT( %s USING utf8mb4 ) AS BINARY )",
            $post_id,
            $meta_key,
            (string) $stored
        );
    }

    /**
     * Whether a statement on its way to the database is the write of the metadata function that was called at that depth of
     * the hooks. A read is not, nor what a callback writes itself, which runs deeper, nor what goes to another table.
     *
     * WordPress chooses its table before any callback, and once more for the first row of a key. A callback can have left the
     * request on another site of the network by then, and another one can have come back since: what would go to the table of any
     * other site is a write too, to hold back.
     *
     * @param string $sql   The statement.
     * @param int    $depth The depth of the function.
     * @param string $table The table of the post, as a pattern.
     * @return bool
     */
    private function writes_metadata( $sql, $depth, $table ): bool
    {
        return $depth === $this->hook_depth() && $this->writes_to( $sql, $table . '|' . preg_quote( $GLOBALS['wpdb']->base_prefix, '/' ) . '(?:\d+_)?postmeta' );
    }

    /**
     * A statement without the comments that another plugin has put after it: the conditions of the plugin come next. The server
     * runs one that begins with an exclamation mark, or with "M!" on MariaDB: that one stays. The search starts from the end, as
     * a title can hold the same signs.
     */
    private function without_notes( $sql ): string
    {
        $sql = rtrim( $sql );
        while ( '*/' === substr( $sql, -2 ) ) {
            $at = strrpos( $sql, '/*' );
            if ( false === $at || preg_match( '#^/\*M?!#', substr( $sql, $at, 4 ) ) ) {
                break;
            }
            $sql = rtrim( substr( $sql, 0, $at ) );
        }

        return $sql;
    }

    /**
     * Runs a metadata function of WordPress, with its filters and its events. It writes by row ID alone, or adds a row
     * whatever the post has received meanwhile: its statement gets its conditions on its way to the database, and must
     * change one row, no more. A table that has lost its primary key may hold two rows of one ID.
     *
     * A row is added by an INSERT of one row, whose post ID is NULL unless both conditions hold: the database then
     * refuses it, which is its answer, and no error to show. INSERT ... SELECT would keep every other insert in the table
     * waiting for as long as it waits itself.
     *
     * wpdb keeps what it knows of a statement until the next one has passed its filters. What became of this one is read
     * while it is still the last one: before a callback sends its own, or an object cache that the site keeps in the
     * database, and before WordPress announces a removal, which it does whatever became of it.
     *
     * One filter does it all, the first one of the "query" hook, and it sends nothing itself: before WordPress 4.7, a
     * statement sent from inside a callback of that hook ends the callbacks of the statement under way.
     *
     * A filter may answer in the place of WordPress: a refusal, or "done" as SEOPress does for a role that may not edit
     * the keyword. A callback may also change the row, before that statement or after it: see verify_storage().
     *
     * @param callable $write     Calls the function.
     * @param string   $condition What the row, or the post, must still be.
     * @param string   $event     The event that WordPress fires once its statement has run, when the plugin has to hear of
     *                            it first: a new row, or a removal, which WordPress announces whatever became of it.
     * @param int      $row       The ID of the row to remove, with that event.
     * @return int|bool What the function answers.
     * @throws \RuntimeException When it has written nothing.
     */
    private function write_meta( callable $write, $condition, $event = '', $row = 0 )
    {
        global $wpdb;

        $this->require_transaction();
        $condition = $wpdb->prepare( "EXISTS ( SELECT 1 FROM {$wpdb->options} AS witness WHERE witness.option_name = %s AND CAST( witness.option_value AS BINARY ) = CAST( CONNECTION_ID() AS BINARY ) )", $this->afkw_witness ) . ' AND ' . $condition;
        $table     = preg_quote( $wpdb->postmeta, '/' );
        // The statement of the function itself runs in the "query" filter alone. What a callback writes runs deeper.
        $depth     = $this->hook_depth() + 1;
        $mine      = null;
        $new       = false;
        $told      = null;
        $shown     = null;
        // Once the statement is the last one that wpdb has sent: another plugin may have added a comment after it.
        $read      = function () use ( $wpdb, &$mine, &$told, &$shown ) {
            if ( null === $mine || 0 !== strpos( (string) ( $wpdb->last_query ?? '' ), $mine ) ) {
                return;
            }
            $told = array_merge( [ (int) $wpdb->rows_affected, (string) $wpdb->last_error ], $this->link_error() );
            if ( null !== $shown ) {
                // The others are shown their errors as before.
                $wpdb->suppress_errors( $shown );
                $shown = null;
            }
        };
        $guard     = function ( $sql ) use ( $wpdb, $condition, $table, $depth, $read, &$mine, &$new, &$shown ) {
            $read();
            if ( ! $this->writes_metadata( $sql, $depth, $table ) ) {
                return $sql;
            }
            $sql = $this->without_notes( $sql );
            // WordPress sends one statement to that table, in one of three forms. Another form, a second statement, or
            // one that would go on another connection than the one of the transaction, is not sent. A statement that
            // does nothing goes in its place: wpdb then keeps the ID of the row that it has just added, and has no empty
            // statement to send, as it does before WordPress 5.3.
            $adds = 1 === preg_match( "/^(INSERT INTO `$table` \(`post_id`, `meta_key`, `meta_value`\) VALUES \()(\d+)(,.*\))$/Ds", $sql, $parts );
            if ( null !== $mine || ! $this->same_link()
                || ( ! $adds && ! preg_match( "/^(?:UPDATE|DELETE FROM) `$table` .*WHERE `meta_id` = '?\d+'?$/Ds", $sql ) ) ) {
                return 'DO 0';
            }
            $new = $adds;
            if ( $new ) {
                // The refusal of a new row may be the answer of the database to its conditions, and no error to show.
                $shown = $wpdb->suppress_errors( true );
            }
            $sent = $new
                ? $parts[1] . "( SELECT post_id FROM ( SELECT {$parts[2]} AS post_id FROM DUAL WHERE $condition LIMIT 1 ) AS kept )" . $parts[3]
                : $sql . ' AND ' . $condition;
            // wpdb::prepare() has put a mark in the place of each "%", which WordPress takes away in a later filter of this
            // hook: the statement is kept as wpdb will then hold it.
            $mine = method_exists( $wpdb, 'remove_placeholder_escape' ) ? $wpdb->remove_placeholder_escape( $sent ) : $sent;

            return $sent;
        };
        $heard     = function () use ( $wpdb, $depth, $event, $row, $read, &$told, &$shown, &$heard ) {
            if ( $depth !== $this->hook_depth() ) {
                return;
            }
            if ( class_exists( 'WP_Hook' ) ) {
                // When a callback alone in its priority removes itself, WordPress skips the next priority if a lower one is
                // left: this one leaves before the others run. Before WordPress 4.7, leaving is what skips the next one.
                remove_filter( $event, $heard, PHP_INT_MIN );
            }
            $read();
            if ( null !== $shown ) {
                // The event tells that the statement is over, even where a layer does not say which one it ran last.
                $wpdb->suppress_errors( $shown );
                $shown = null;
            }
            // Before the others hear of a removal that did not happen, or that nothing vouches for. A refusal noted since,
            // as when the statement of an object cache kept in the database met a deadlock, may have undone it with the
            // whole transaction: the server is asked, from this event and not from the "query" hook. Once the transaction
            // is over, the row tells: it is back, unless a callback had committed on its way, and the removal then stands.
            if ( 'deleted_post_meta' === $event && ( 1 !== ( $told[0] ?? null ) || ( $this->transaction_lost() && ! $this->row_gone( $row ) ) ) ) {
                throw new \RuntimeException( 'afkw-unwritten' );
            }
        };

        $running = is_array( $GLOBALS['wp_current_filter'] ?? null ) ? count( $GLOBALS['wp_current_filter'] ) : null;
        add_filter( 'query', $guard, PHP_INT_MIN );
        if ( '' !== $event ) {
            add_action( $event, $heard, PHP_INT_MIN, 0 );
        }
        try {
            $done = $write();
        } catch ( \RuntimeException $error ) {
            if ( 'afkw-unwritten' !== $error->getMessage() ) {
                throw $error;
            }
            $done = false;
            if ( null !== $running ) {
                // WordPress keeps on its list the event that an exception has cut short: this one is not running.
                array_splice( $GLOBALS['wp_current_filter'], $running );
            }
        } finally {
            remove_filter( 'query', $guard, PHP_INT_MIN );
            if ( '' !== $event ) {
                remove_filter( $event, $heard, PHP_INT_MIN );
            }
            $read();
            if ( null !== $shown ) {
                $wpdb->suppress_errors( $shown );
            }
            // WordPress has chosen its table before any callback: the work goes on where it began.
            $this->back_to( $this->afkw_place );
        }

        if ( null === $mine ) {
            // A filter has answered in the place of WordPress, or the statement was not one to send.
            throw new \RuntimeException( $done ? 'afkw-changed' : 'afkw-storage' );
        }
        list( $rows, $said, $code, $link ) = $told ?? [ null, '', 0, '' ];
        if ( $done && ( null === $rows || 1 === $rows ) ) {
            // One row. When a layer that replaces wpdb does not say which statement it ran last, WordPress alone answers.
            return $done;
        }
        if ( $new && 1048 === $code && '' !== $said && $said === $link ) {
            // The answer of the database to the conditions of a new row: see refusals(). It is no error to quote either.
            $this->afkw_no    = $said;
            $wpdb->last_error = $said === $wpdb->last_error ? '' : $wpdb->last_error;
            $said             = '';
        }
        // The statement reached the database, which found nothing to change: one of its conditions no longer holds. A
        // table that has lost its AUTO_INCREMENT gives 0 as the ID of a new row, where rows can share it, and a
        // statement that changed two rows of one ID is undone with the transaction.
        $this->require_change( 0 === $rows && '' === $said ? 0 : false );
    }

    /**
     * The last error of the connection, as mysqli gives it: its number and its message, 0 and '' when they cannot be read.
     *
     * @return array{0: int, 1: string}
     */
    private function link_error(): array
    {
        global $wpdb;

        try {
            return [ (int) ( $wpdb->dbh->errno ?? 0 ), (string) ( $wpdb->dbh->error ?? '' ) ];
        } catch ( \Throwable $error ) {
            return [ 0, '' ];
        }
    }

    /**
     * Whether a row is gone, as the table tells now. Since WordPress 5.0, a filter may answer in the place of the table,
     * with the copy that another plugin keeps of the row: the last callback of that filter leaves the answer to the
     * table. The read must be the last statement that wpdb has sent: a callback added meanwhile, or a filter that keeps
     * the read from leaving, vouches for nothing. A read that fails tells nothing either.
     */
    private function row_gone( $meta_id ): bool
    {
        global $wpdb;

        $table = static function () {
            return null;
        };
        add_filter( 'get_post_metadata_by_mid', $table, PHP_INT_MAX, 0 );
        try {
            $row = get_metadata_by_mid( 'post', $meta_id );
        } finally {
            remove_filter( 'get_post_metadata_by_mid', $table, PHP_INT_MAX );
        }

        return false === $row && '' === $wpdb->last_error
            && 0 === strpos( (string) ( $wpdb->last_query ?? '' ), "SELECT * FROM {$wpdb->postmeta} WHERE meta_id = " );
    }

    /**
     * Sends a statement that holds a text, with the check that wpdb::update() makes: by the character set of its
     * column. wpdb::query() goes by the narrowest one of the table. It would refuse an emoji on a site where the
     * values were converted to utf8mb4 by hand, and not the keys.
     *
     * @param string   $table  Table that holds the text.
     * @param string   $column Its column.
     * @param callable $send   Sends the statement.
     * @return int|bool The answer of wpdb::query().
     */
    private function send_text( $table, $column, callable $send )
    {
        $charset = $this->by_column( $table, $column );

        add_filter( 'pre_get_table_charset', $charset, PHP_INT_MAX, 2 );
        try {
            return $send();
        } finally {
            remove_filter( 'pre_get_table_charset', $charset, PHP_INT_MAX );
        }
    }

    /** What tells wpdb the character set of one column when it asks for the one of the whole table: see send_text(). */
    private function by_column( $table, $column ): \Closure
    {
        global $wpdb;

        $reading = false;

        return static function ( $known, $asked ) use ( $wpdb, $table, $column, &$reading ) {
            if ( $reading || $asked !== $table ) {
                return $known;
            }
            // wpdb first reads the columns of the table, and asks here again on the way.
            $reading = true;
            $known   = $wpdb->get_col_charset( $table, $column );
            $reading = false;

            return $known;
        };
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
     * other rows stay as they are. Checked before the commit (see verify_storage()).
     *
     * @param int    $post_id  Post ID.
     * @param string $meta_key Meta key.
     * @param string $value    Value to write.
     * @return array{status: string, value: string, meta_id?: int, meta_created?: bool, key?: string, rows?: array}
     * @throws \RuntimeException When the storage could not be read or written.
     */
    private function meta_fill_locked( $post_id, $meta_key, $value ): array
    {
        $rows = $this->meta_rows_locked( $post_id, $meta_key );

        if ( $this->meta_value_holds_keyword( reset( $rows ) ) || '' !== $this->read_meta_keyword( $post_id, $meta_key ) ) {
            return [ 'status' => 'present', 'value' => '' ];
        }

        $this->add_witness();
        $created = empty( $rows );
        if ( $created ) {
            $meta_id = $this->add_meta( $post_id, $meta_key, $value );
        } else {
            $meta_id = (int) key( $rows );
            $this->change_meta( $post_id, $meta_key, $meta_id, $rows[ $meta_id ], $value );
        }
        $rows[ $meta_id ] = $value;

        return [
            'status' => 'written', 'value' => $value, 'meta_id' => $meta_id, 'meta_created' => $created,
            'key' => $meta_key, 'rows' => $rows,
        ];
    }

    /** A raw row check alone misses WordPress metadata filters and stale cache entries. */
    private function read_meta_keyword( $post_id, $key ): string
    {
        global $wpdb;

        $this->require_site();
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
        if ( key( $rows ) !== ( $entry['meta_id'] ?? null ) || reset( $rows ) !== $entry['value']
            || ! is_bool( $entry['meta_created'] ?? null )
            || '' === $this->read_meta_keyword( $post_id, $meta_key ) ) {
            if ( $this->is_deleted( $post_id, $rows ) ) {
                return [];
            }
            throw new \RuntimeException( 'afkw-changed' );
        }

        $created = $entry['meta_created'];
        if ( $created ) {
            unset( $rows[ $entry['meta_id'] ] );
        } else {
            $rows[ $entry['meta_id'] ] = '';
        }
        $shown = (string) reset( $rows );
        if ( $shown === $entry['value'] ) {
            // An identical neighbour would leave the exact same keyword visible.
            throw new \RuntimeException( 'afkw-changed' );
        }

        $this->add_witness();
        if ( $created ) {
            $this->remove_meta( $post_id, $meta_key, $entry['meta_id'], $entry['value'] );
        } else {
            $this->change_meta( $post_id, $meta_key, $entry['meta_id'], $entry['value'], '' );
        }

        return [ 'key' => $meta_key, 'value' => $shown, 'rows' => $rows ];
    }

    /**
     * A log entry can go by itself only when the post and all its keyword rows are gone. Even a translated or empty
     * AIOSEO copy still needs review. A failed read proves nothing.
     */
    private function is_deleted( $post_id, $rows, $check_mirror = false ): bool
    {
        global $wpdb;

        $this->require_site();
        if ( $rows || get_post( $post_id ) ) {
            return false;
        }
        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return ! $check_mirror || ! $this->meta_rows_locked( $post_id, '_aioseo_focus_keyword' );
    }

    /**
     * Run after all synchronous callbacks, and after the log where there is one, for both directions: the reader of the SEO plugin,
     * then the rows, which no callback can change without being seen.
     */
    private function verify_storage( $post_id, $expected )
    {
        $this->verify_reader( $post_id, $expected );
        $this->verify_rows( $post_id, $expected );
    }

    /**
     * Whether the reader of the SEO plugin, for which other plugins can answer, shows a keyword, or none: one that they put in lower
     * case, or translate, is still the one that was written. Their callbacks may store something meanwhile.
     */
    private function verify_reader( $post_id, $expected )
    {
        $key = $expected['key'] ?? null;
        if ( null !== $key ) {
            if ( $key !== $this->meta_key() || ( '' === $this->read_meta_keyword( $post_id, $key ) ) !== ( '' === $expected['value'] ) ) {
                throw new \RuntimeException( 'afkw-changed' );
            }
            return;
        }

        $this->check_aioseo_reader( $post_id, $expected['row_id'], $expected['value'] );
        if ( ! $this->uses_aioseo_focus_keyword_storage() || $this->aioseo_effective_focus_keyword( $expected['rows'][0] ) !== $expected['value'] ) {
            throw new \RuntimeException( 'afkw-changed' );
        }
    }

    /**
     * Whether the rows are still those that the write has left, as the table holds them. No other plugin is asked: this comes last.
     */
    private function verify_rows( $post_id, $expected )
    {
        $kept = isset( $expected['key'] )
            ? $this->meta_rows_locked( $post_id, $expected['key'] ) === $expected['rows']
            : $this->aioseo_rows_locked( $post_id ) === $expected['rows']
                && ( null === $expected['mirrors'] || $this->meta_rows_locked( $post_id, '_aioseo_focus_keyword' ) === $expected['mirrors'] );
        if ( ! $kept ) {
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
        $engines = $this->table_engines();

        return null === $engines ? null : isset( $engines['focus_keyword'] );
    }

    /**
     * The AIOSEO rows of a post, by ascending ID (AIOSEO reads the first one), locked until the end of the
     * transaction. A row another request creates meanwhile is caught before the commit (see verify_storage()).
     *
     * @param int $post_id Post ID.
     * @return array<int, array> id, keyphrases and, from AIOSEO 5, focus_keyword.
     * @throws \RuntimeException When the read failed.
     */
    private function aioseo_rows_locked( $post_id ): array
    {
        global $wpdb;

        $this->require_transaction();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT *, CONCAT_WS( '-', LENGTH( keyphrases ), CRC32( keyphrases ) ) AS afkw_mark
            FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d ORDER BY id ASC FOR UPDATE",
            $post_id
        ), ARRAY_A );

        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return array_map( function ( $row ) {
            $this->afkw_marks[ (int) $row['id'] ] = (string) $row['afkw_mark'];

            return array_intersect_key( $row, array_flip( [ 'id', 'keyphrases', 'focus_keyword' ] ) );
        }, $rows );
    }

    /**
     * The focus keyword AIOSEO's own reader returns for a row.
     *
     * AIOSEO 5 is asked: the focus_keyword column when it is a non-empty string in PHP's sense ("0" is empty), else
     * the focus keyphrase, sanitized, trimmed, at most 255 characters. AIOSEO 5.0.0 only reads its column: a keyphrase
     * it does not show is a keyword here, so that nothing writes over it. AIOSEO 4 shows the focus keyphrase as stored,
     * and is not asked: before 4.2.2, its getKeyphrasesDefaults() took no row and answered with an empty keyphrase.
     *
     * @param array $row Columns keyphrases and, from AIOSEO 5, focus_keyword; empty without a row.
     * @return string
     */
    private function aioseo_effective_focus_keyword( $row ): string
    {
        // Native, read-only helper: getPost() would read the row once more, with its migrations.
        $model  = '\AIOSEO\Plugin\Common\Models\Post';
        $legacy = json_decode( (string) ( $row['keyphrases'] ?? '' ) );
        if ( is_callable( [ $model, 'getKeywordColumnsWithLegacyFallback' ] ) ) {
            $columns = $model::getKeywordColumnsWithLegacyFallback( (object) [
                'focus_keyword' => $row['focus_keyword'] ?? null,
                'keyphrases'    => $legacy,
            ] );
            return (string) ( $columns['focus_keyword'] ?? '' );
        }

        // Asked by its name: AIOSEO 4 can stand on a table that a later one has left, with a column it does not show.
        $column  = is_callable( [ $model, 'getFocusKeywordDefaults' ] ) ? $model::getFocusKeywordDefaults( $row['focus_keyword'] ?? null ) : '';
        $keyword = '' !== $column ? $column : ( $legacy->focus->keyphrase ?? '' );

        return is_scalar( $keyword ) ? (string) $keyword : '';
    }

    /** AIOSEO's own database object, which keeps a table prefix and a cache. Before AIOSEO 4.1.9, "core" did not hold it. */
    private function aioseo_db()
    {
        $aioseo = function_exists( 'aioseo' ) ? aioseo() : null;

        return $aioseo->core->db ?? $aioseo->db ?? null;
    }

    /**
     * AIOSEO's database object, ready to read what was written here in this same request.
     *
     * @throws \RuntimeException When AIOSEO was left on another site of the network: it would read there the row of
     *                           the same post ID, and its model could save it.
     */
    private function aioseo_db_of_this_site()
    {
        global $wpdb;

        $db = $this->aioseo_db();
        if ( ( $db->prefix ?? $wpdb->prefix ) !== $wpdb->prefix ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
        $this->aioseo_bust_cache();

        return $db;
    }

    /** The rows of a post as AIOSEO's own query returns them, without the migrations of its model. */
    private function aioseo_native_rows( $post_id ): array
    {
        global $wpdb;

        $rows = $this->aioseo_db_of_this_site()->start( 'aioseo_posts' )->where( 'post_id', $post_id )->orderBy( 'id ASC' )->run()->result();
        if ( '' !== $wpdb->last_error ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return array_map( function ( $row ) {
            return (array) $row;
        }, $rows );
    }

    /**
     * AIOSEO's model of a post. Reading it can run AIOSEO's migrations, which save the whole row by its ID as it was
     * read, over what somebody else has saved since. They have their turn when AIOSEO itself reads the post: here, the
     * statement that would write is replaced by one that does nothing, and the model is the row as it is stored.
     */
    private function aioseo_model( $post_id )
    {
        global $wpdb;

        $this->aioseo_db_of_this_site();
        $table = preg_quote( $wpdb->prefix . 'aioseo_posts', '/' );
        $guard = function ( $sql ) use ( $wpdb, $table ) {
            // Only what does not change that table goes on.
            if ( ! $this->writes_to( $sql, $table, true ) ) {
                return $sql;
            }
            // No row was added: AIOSEO must not take the ID of an earlier one for it.
            $wpdb->insert_id = 0;

            return 'DO 0';
        };

        add_filter( 'query', $guard, PHP_INT_MIN );
        try {
            return \AIOSEO\Plugin\Common\Models\Post::getPost( $post_id );
        } finally {
            remove_filter( 'query', $guard, PHP_INT_MIN );
        }
    }

    /**
     * Runs AIOSEO's own code, and stops the operation when the database refused one of its statements, even if a later
     * one succeeded: some versions of AIOSEO tell nobody. A statement refused to another plugin meanwhile only matters
     * if it ended the transaction, which the next one of this plugin checks.
     */
    private function aioseo_call( callable $call, ...$arguments )
    {
        global $wpdb;

        $this->require_transaction();
        $table    = $wpdb->prefix . 'aioseo_';
        $refused  = count( $this->refusals( $table ) );
        $returned = $call( ...$arguments );

        if ( $refused !== count( $this->refusals( $table ) ) ) {
            throw new \RuntimeException( 'afkw-storage' );
        }

        return $returned;
    }

    /**
     * Checks whether AIOSEO shows a keyword for the post, before a change and again after the callbacks, when a filter can
     * change that: see verify_storage(). Only a filtered model needs a full getPost() read.
     */
    private function check_aioseo_reader( $post_id, $row_id, $expected )
    {
        if ( ! has_filter( 'aioseo_get_post' ) ) {
            return;
        }

        $post  = $this->aioseo_call( [ $this, 'aioseo_model' ], $post_id );
        $shown = [ 'focus_keyword' => $post->focus_keyword ?? null, 'keyphrases' => wp_json_encode( $post->keyphrases ?? null ) ];
        if ( ( '' === $this->aioseo_effective_focus_keyword( $shown ) ) !== ( '' === $expected )
            || (int) ( $post->id ?? 0 ) !== $row_id || (int) ( $post->post_id ?? 0 ) !== $post_id ) {
            throw new \RuntimeException( 'afkw-changed' );
        }
    }

    /**
     * The legacy keyphrases value with a new focus keyphrase. Additional keyphrases, scores, synonyms and saved
     * analyses are kept.
     *
     * @param mixed  $keyphrases    Raw keyphrases column.
     * @param string $focus_keyword New focus keyphrase ('' to clear it).
     * @return string
     */
    private function aioseo_keyphrases_with_focus( $keyphrases, $focus_keyword ): string
    {
        $data = json_decode( (string) $keyphrases );

        if ( ( ! is_object( $data ) && ! in_array( $keyphrases, [ null, '', '[]', 'null' ], true ) )
            || ( isset( $data->focus ) && ! is_object( $data->focus ) && [] !== $data->focus ) ) {
            // Never replace an unreadable payload with a new JSON object.
            throw new \RuntimeException( 'afkw-changed' );
        }
        if ( ! is_object( $data ) ) {
            $data = new \stdClass();
        }

        $focus = empty( $data->focus ) ? [ 'score' => 0, 'analysis' => [] ] : (array) $data->focus;
        $data->focus = (object) ( [ 'keyphrase' => $focus_keyword ] + $focus );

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
     * Fills the AIOSEO focus keyword of a locked post whose keyword is empty for AIOSEO's reader. The
     * first row is updated in its two keyword places only. A post without a row first gets an empty one,
     * built by AIOSEO's model with its per-post defaults, and that row is read again under lock before
     * it is filled. The copies follow, after the table. Checked before the commit (see verify_storage()).
     *
     * @param int    $post_id   Post ID.
     * @param string $title     Sanitized title.
     * @param string $post_type Its type.
     * @return array{status: string, value: string, row_id?: int, aioseo_places?: array, rows?: array, mirrors?: array|null}
     * @throws \RuntimeException When the storage could not be read or written; afkw-raced when another request
     *                           saved the first row of the post meanwhile, afkw-changed when that row is gone at
     *                           the second attempt (see sync_operation()).
     */
    private function aioseo_fill_locked( $post_id, $title, $post_type ): array
    {
        $has_column = (bool) $this->aioseo_has_focus_keyword_column();
        $rows       = $this->aioseo_rows_locked( $post_id );
        if ( empty( $rows ) && $this->afkw_again ) {
            throw new \RuntimeException( 'afkw-changed' );
        }

        if ( '' !== $this->aioseo_effective_focus_keyword( $rows[0] ?? [] ) ) {
            return [ 'status' => 'present', 'value' => '' ];
        }

        // Read the translation rows before the table write. A copy which is already
        // populated belongs to its author, even if it happens to equal this title.
        $mirror = $this->aioseo_mirrors() ? $this->meta_rows_locked( $post_id, '_aioseo_focus_keyword' ) : null;
        // Without any copy, the first one is added.
        $copied = [] === $mirror || count( (array) $mirror ) !== count( array_filter( (array) $mirror, [ $this, 'meta_value_holds_keyword' ] ) );
        $value  = $this->value_to_write( $title, $post_type, $copied );

        $this->add_witness();
        if ( empty( $rows ) ) {
            // AIOSEO 5.0.7 turns an insert into an update of the row another request has just saved for
            // the post. The model therefore creates the row without a keyword, which leaves such a row as
            // it is, and the row is read again under lock: a keyword found there belongs to its author.
            $row_id = $this->aioseo_create_row( $post_id );
            $rows = $this->aioseo_rows_locked( $post_id );
            if ( [ $row_id ] !== array_map( 'intval', array_column( $rows, 'id' ) ) ) {
                // Before 5.0.7 no unique index stops another request from inserting its own first row beside
                // this one. The post keeps theirs: this attempt is undone, and the next one reads that row.
                throw new \RuntimeException( 'afkw-raced' );
            }
            if ( '' !== $this->aioseo_effective_focus_keyword( $rows[0] ) ) {
                return [ 'status' => 'present', 'value' => '' ];
            }
        }

        $row_id = (int) $rows[0]['id'];
        // A non-empty raw value can disappear through native normalization. Never adopt it.
        if ( '' !== ( $this->aioseo_focus_keyphrase( $rows[0] ) ?? '' ) || '' !== ( $rows[0]['focus_keyword'] ?? '' ) ) {
            return [ 'status' => 'conflict', 'value' => '' ];
        }
        $this->check_aioseo_reader( $post_id, $row_id, '' );
        $stored = $rows[0];
        $rows[0]['keyphrases'] = $this->aioseo_keyphrases_with_focus( $stored['keyphrases'] ?? null, $value );
        if ( $has_column ) {
            $rows[0]['focus_keyword'] = $value;
        }
        $this->aioseo_update_locked( $post_id, $stored, $rows[0] );

        // Only the empty copies are filled. A post without any copy receives its first one.
        $copies = [];
        foreach ( (array) $mirror as $id => $copy ) {
            if ( ! $this->meta_value_holds_keyword( $copy ) ) {
                $this->change_meta( $post_id, '_aioseo_focus_keyword', $id, $copy, $value );
                $copies[]      = $id;
                $mirror[ $id ] = $value;
            }
        }
        if ( [] === $mirror ) {
            $copies = [ $this->add_meta( $post_id, '_aioseo_focus_keyword', $value ) ];
            $mirror = [ $copies[0] => $value ];
        }

        // Keep the IDs of the copies in the log and their expected state in memory.
        return [
            'status' => 'written', 'value' => $value, 'row_id' => $row_id,
            'aioseo_places' => [ 'keyphrases' => true, 'focus_keyword' => $has_column, 'mirror' => null === $mirror ? null : $copies ],
            'rows' => $rows, 'mirrors' => $mirror,
        ];
    }

    /**
     * Writes the keyword places of a locked AIOSEO row, as long as the witness exists, on this session, and the row is still
     * the one of the post, with what was read in both places.
     *
     * wpdb::update() would also count the bytes of a latin1 column, where the database counts characters, and refuse
     * a long accented title.
     *
     * @param int   $post_id Post ID.
     * @param array $stored  The row as it was read.
     * @param array $row     The same, with its new keyphrases and, from AIOSEO 5, its new focus_keyword: NULL without one.
     * @return void
     * @throws \RuntimeException When the row could not be written.
     */
    private function aioseo_update_locked( $post_id, $stored, $row )
    {
        global $wpdb;

        $this->require_transaction();
        $witness = $this->afkw_witness;
        $now     = gmdate( 'Y-m-d H:i:s' );
        if ( array_key_exists( 'focus_keyword', $row ) ) {
            $changed = $this->send_text( $wpdb->prefix . 'aioseo_posts', 'focus_keyword', static function () use ( $wpdb, $witness, $post_id, $stored, $row, $now ) {
                return $wpdb->query( $wpdb->prepare(
                    "UPDATE {$wpdb->prefix}aioseo_posts AS kept INNER JOIN {$wpdb->options} AS witness ON witness.option_name = %s AND CAST( witness.option_value AS BINARY ) = CAST( CONNECTION_ID() AS BINARY )
                    SET kept.keyphrases = %s, kept.focus_keyword = NULLIF( %s, '' ), kept.updated = %s WHERE kept.id = %d AND kept.post_id = %d
                    AND CAST( CONVERT( COALESCE( kept.keyphrases, '' ) USING utf8mb4 ) AS BINARY ) = CAST( CONVERT( %s USING utf8mb4 ) AS BINARY )
                    AND CAST( CONVERT( COALESCE( kept.focus_keyword, '' ) USING utf8mb4 ) AS BINARY ) = CAST( CONVERT( %s USING utf8mb4 ) AS BINARY )",
                    $witness,
                    $row['keyphrases'],
                    (string) $row['focus_keyword'],
                    $now,
                    $row['id'],
                    $post_id,
                    (string) $stored['keyphrases'],
                    (string) $stored['focus_keyword']
                ) );
            } );
        } else {
            $changed = $this->send_text( $wpdb->prefix . 'aioseo_posts', 'keyphrases', static function () use ( $wpdb, $witness, $post_id, $stored, $row, $now ) {
                return $wpdb->query( $wpdb->prepare(
                    "UPDATE {$wpdb->prefix}aioseo_posts AS kept INNER JOIN {$wpdb->options} AS witness ON witness.option_name = %s AND CAST( witness.option_value AS BINARY ) = CAST( CONNECTION_ID() AS BINARY )
                    SET kept.keyphrases = %s, kept.updated = %s WHERE kept.id = %d AND kept.post_id = %d
                    AND CAST( CONVERT( COALESCE( kept.keyphrases, '' ) USING utf8mb4 ) AS BINARY ) = CAST( CONVERT( %s USING utf8mb4 ) AS BINARY )",
                    $witness,
                    $row['keyphrases'],
                    $now,
                    $row['id'],
                    $post_id,
                    (string) $stored['keyphrases']
                ) );
            } );
        }

        $this->require_change( $changed );
    }

    /**
     * Creates the AIOSEO row of a locked post through AIOSEO's model, so that its per-post defaults apply.
     * No keyword is set on the model: when its insert meets a row that another request has just saved
     * (unique post_id, AIOSEO 5.0.7), the model updates that row with the fields changed here, and none is.
     *
     * @param int $post_id Post ID.
     * @return int ID of the post's row: the new one, or the one the insert met.
     * @throws \RuntimeException When the row could not be created; afkw-raced when the model found one.
     */
    private function aioseo_create_row( $post_id ): int
    {
        $post = $this->aioseo_call( [ $this, 'aioseo_model' ], $post_id );

        if ( $post->exists() ) {
            // Another request has saved the row since the locked read, and the model read it without a lock: the
            // next attempt locks it before it decides.
            throw new \RuntimeException( 'afkw-raced' );
        }

        // AIOSEO compares the model with the values it noted in getPost(). Note them again here, so
        // that a field a filter changed on the unsaved model is not written over the row of another request.
        if ( is_callable( [ $post, 'setInsertBaseline' ] ) ) {
            $post->setInsertBaseline();
        }

        $this->aioseo_call( [ $post, 'save' ] );

        if ( empty( $post->id ) ) {
            // Nothing was inserted, and the database said nothing: a filter has stopped the statement.
            throw new \RuntimeException( 'afkw-storage' );
        }

        // After a conflict the model holds the row of the other request: only its ID is used.
        return (int) $post->id;
    }

    /** The focus keyphrase that the JSON of a row holds, whoever wrote it and however it is laid out: null without one. */
    private function aioseo_focus_keyphrase( $row )
    {
        return json_decode( (string) ( $row['keyphrases'] ?? '' ) )->focus->keyphrase ?? null;
    }

    /** Check each raw place separately. An equivalent fallback is not proof of ownership. */
    private function aioseo_matches( $row, $has_column, $value ): bool
    {
        return $this->aioseo_focus_keyphrase( $row ) === $value && ( ! $has_column || $row['focus_keyword'] === $value );
    }

    /** Validate every recorded place before changing any of them, then recheck after the callbacks. */
    private function aioseo_clear_locked( $post_id, $entry ): array
    {
        $value  = $entry['value'];
        $places = $entry['aioseo_places'] ?? null;
        $copies = $places['mirror'] ?? null;
        $column = $this->aioseo_has_focus_keyword_column();
        $rows   = $this->aioseo_rows_locked( $post_id );
        $row    = $rows[0] ?? [ 'id' => 0 ];
        if ( true !== ( $places['keyphrases'] ?? null ) || $column !== ( $places['focus_keyword'] ?? null )
            || $this->aioseo_mirrors() !== is_array( $copies ) || (int) $row['id'] !== ( $entry['row_id'] ?? null )
            || ! $this->aioseo_matches( $row, $column, $value ) || $this->aioseo_effective_focus_keyword( $row ) !== $value ) {
            if ( $this->is_deleted( $post_id, $rows, $column || is_array( $copies ) ) ) {
                return [];
            }
            throw new \RuntimeException( 'afkw-changed' );
        }

        $this->check_aioseo_reader( $post_id, $entry['row_id'], $value );
        $mirror = null === $copies ? null : $this->meta_rows_locked( $post_id, '_aioseo_focus_keyword' );
        foreach ( (array) $copies as $id ) {
            if ( ( $mirror[ $id ] ?? null ) !== $value ) {
                throw new \RuntimeException( 'afkw-changed' );
            }
        }

        $rows[0]['keyphrases'] = $this->aioseo_keyphrases_with_focus( $row['keyphrases'], '' );
        if ( $column ) {
            $rows[0]['focus_keyword'] = null;
        }
        $this->add_witness();
        $this->aioseo_update_locked( $post_id, $row, $rows[0] );
        foreach ( (array) $copies as $id ) {
            $this->change_meta( $post_id, '_aioseo_focus_keyword', $id, $value, '' );
            $mirror[ $id ] = '';
        }

        return [ 'value' => '', 'row_id' => $entry['row_id'], 'rows' => $rows, 'mirrors' => $mirror ];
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
        if ( ! $this->aioseo_has_focus_keyword_column() || ! is_callable( [ $model, 'getLocalizedMetaMap' ] ) ) {
            return false;
        }
        $map = $model::getLocalizedMetaMap();
        return '_aioseo_focus_keyword' === ( $map['focus_keyword'] ?? null );
    }

    /**
     * Drops AIOSEO's in-memory cache of its posts table, so that its own reader sees what was written
     * here in this same request.
     *
     * @return void
     */
    private function aioseo_bust_cache()
    {
        $db = $this->aioseo_db();

        if ( is_callable( [ $db, 'bustCache' ] ) ) {
            $db->bustCache( 'aioseo_posts' );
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
            $id = is_array( $entry ) ? $entry['post_id'] ?? null : null;
            if ( ( ! is_int( $id ) && ! is_string( $id ) ) || (int) $id <= 0 || (string) (int) $id !== (string) $id
                || ! is_string( $entry['post_title'] ?? null ) ) {
                return false;
            }
            foreach ( [ 'provider', 'value', 'revision' ] as $field ) {
                if ( ! is_string( $entry[ $field ] ?? '' ) ) {
                    return false;
                }
            }
            foreach ( [ 'created_at', 'updated_at' ] as $field ) {
                if ( ! is_numeric( $entry[ $field ] ?? 0 ) ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * The log as WordPress gives it, a filter of another plugin included, and not locked: it is read again from the database
     * once its cached copies are dropped.
     *
     * @return mixed null when it does not exist.
     * @throws \RuntimeException When the read failed.
     */
    private function read_log()
    {
        global $wpdb;

        $this->forget_option( 'afkw_autokeyword_logs' );
        $entries = get_option( 'afkw_autokeyword_logs', null );

        if ( '' !== $wpdb->last_error ) {
            // WordPress has just noted that the option does not exist.
            wp_cache_delete( 'notoptions', 'options' );
            throw new \RuntimeException( 'afkw-storage' );
        }

        return $entries;
    }

    /**
     * The date of the last sync, written as those of Sync Logs: the clock and the format of the site, in the language of the
     * reader. Before 1.0.14, an English text was stored, which is read too. Anything else is no date of the plugin.
     */
    private function last_synced(): string
    {
        $date = get_option( 'afkw_autokeyword_sync' );
        $time = is_string( $date ) ? strtotime( $date . ' UTC' ) : false;
        if ( false === $time || '0000' === gmdate( 'Y', $time )
            || ! in_array( $date, [ gmdate( 'Y-m-d H:i:s', $time ), gmdate( 'F d, Y h:i:sa', $time ) ], true ) ) {
            return '';
        }

        return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
    }

    /** On the log screen only, distinguish a missing option from a failed or malformed read. */
    private function sync_log_for_display( &$problem ): array
    {
        $problem = '';
        try {
            $entries = $this->read_log();
        } catch ( \RuntimeException $error ) {
            $problem = 'read';
            return [];
        }
        if ( null === $entries ) {
            return [];
        }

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
        $name    = 'afkw_autokeyword_logs';
        $entries = $this->lock_option( $name );
        if ( null === $entries && ! $create ) {
            return [];
        }
        if ( null === $entries ) {
            $this->require_transaction();
            if ( false === $this->add_option_row( $name, maybe_serialize( [] ) ) ) {
                throw new \RuntimeException( 'afkw-storage' );
            }
            $entries = $this->lock_option( $name );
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
            if ( (int) $entry['post_id'] !== $post_id || ( '' !== $provider && $provider !== ( $entry['provider'] ?? '' ) ) ) {
                continue;
            }
            if ( false !== $found ) {
                throw new \RuntimeException( 'afkw-changed' );
            }
            $found = $index;
        }
        return $found;
    }

    /**
     * Whether a place that an entry of the active provider recorded still stores the keyword it recorded,
     * shown or not. An entry that does not say where it wrote, or names a place that cannot exist, counts
     * as stored: it needs a review.
     * Locks the provider's rows in the order the write uses.
     *
     * @throws \RuntimeException When the storage could not be read.
     */
    private function entry_still_stored( $post_id, $entry ): bool
    {
        $value = $entry['value'] ?? '';

        if ( ! $this->uses_aioseo_focus_keyword_storage() ) {
            $id = $entry['meta_id'] ?? null;
            return '' === $value || ! is_int( $id ) || $id <= 0
                || $value === ( $this->meta_rows_locked( $post_id, $this->meta_key() )[ $id ] ?? null );
        }

        // A write records its row, the keyword places it filled there ("keyphrases", and "focus_keyword"
        // when the table had that column) and its copies under "mirror", null when it wrote none. An
        // entry that lacks one of these does not say where it wrote.
        $row_id = $entry['row_id'] ?? null;
        $places = $entry['aioseo_places'] ?? null;
        $mirror = is_array( $places ) && array_key_exists( 'mirror', $places ) ? ( $places['mirror'] ?? [] ) : null;
        if ( '' === $value || ! is_int( $row_id ) || $row_id <= 0 || ! is_array( $mirror )
            || true !== ( $places['keyphrases'] ?? null ) || ! is_bool( $places['focus_keyword'] ?? null ) ) {
            return true;
        }

        foreach ( $this->aioseo_rows_locked( $post_id ) as $row ) {
            // The column counts only if the entry filled it: AIOSEO may have added it since.
            if ( (int) $row['id'] === $row_id
                && ( $value === $this->aioseo_focus_keyphrase( $row )
                    || ( $places['focus_keyword'] && $value === ( $row['focus_keyword'] ?? null ) ) ) ) {
                return true;
            }
        }

        $copies = $mirror ? $this->meta_rows_locked( $post_id, '_aioseo_focus_keyword' ) : [];
        foreach ( $mirror as $id ) {
            if ( ! is_int( $id ) || $id <= 0 || $value === ( $copies[ $id ] ?? null ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Which entry it is, for the page and for the end of a removal: its post and its random revision tell, since another plugin
     * can complete the entries that WordPress gives. One without a revision is known by all that it holds. The server still
     * validates all ownership data.
     */
    private function log_reference( $entry ): string
    {
        return hash( 'sha256', maybe_serialize( isset( $entry['revision'] ) ? [ (int) ( $entry['post_id'] ?? 0 ), $entry['revision'] ] : $entry ) );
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
        if ( array_values( (array) $this->lock_option( 'afkw_autokeyword_logs' ) ) !== $expected ) {
            throw new \RuntimeException( 'afkw-storage' );
        }
    }

    /**
     * Writes the log, as long as the witness exists, on this session, nobody has written the log since it was locked, and
     * the places of the keyword tell the same as the log will: each of those that the new entry names holds its text, or
     * none of those that the entry taken out named still does. The keyword is written first, with the callbacks of the
     * other plugins: once one of them has made the database commit on its way, somebody else can have changed one of these
     * places before the log is written.
     *
     * update_option() would write the log by name, whatever has become of the transaction. No page of the site needs
     * the log: WordPress does not load it with the other options.
     *
     * @param array $entries New entries.
     * @param array $entry   The entry added or taken out.
     * @param bool  $added   Whether it was added.
     * @return void
     * @throws \RuntimeException When the log could not be written.
     */
    private function save_log( $entries, $entry, $added )
    {
        global $wpdb;

        $this->require_transaction();
        $this->afkw_logged = [ $entry, $added ];
        if ( $this->uses_aioseo_focus_keyword_storage() ) {
            $this->require_change( $this->write_aioseo_log( $entries, $entry, $added ) );
            return;
        }

        $witness = $this->afkw_witness;
        $mark    = $this->afkw_marks['afkw_autokeyword_logs'] ?? '';
        $key     = $this->meta_key();
        $changed = $this->send_text( $wpdb->options, 'option_value', static function () use ( $wpdb, $witness, $mark, $entries, $entry, $added, $key ) {
            return $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->options} AS journal INNER JOIN {$wpdb->options} AS witness ON witness.option_name = %s AND CAST( witness.option_value AS BINARY ) = CAST( CONNECTION_ID() AS BINARY )
                SET journal.option_value = %s, journal.autoload = 'no' WHERE journal.option_name = %s AND CONCAT_WS( '-', LENGTH( journal.option_value ), CRC32( journal.option_value ) ) = %s
                AND %d = ( SELECT COUNT(*) FROM {$wpdb->postmeta} AS held WHERE held.meta_id = %d AND held.post_id = %d
                AND CAST( held.meta_key AS BINARY ) = CAST( %s AS BINARY )
                AND CAST( CONVERT( COALESCE( held.meta_value, '' ) USING utf8mb4 ) AS BINARY ) = CAST( CONVERT( %s USING utf8mb4 ) AS BINARY ) )",
                $witness,
                maybe_serialize( $entries ),
                'afkw_autokeyword_logs',
                $mark,
                $added ? 1 : 0,
                $entry['meta_id'],
                $entry['post_id'],
                $key,
                $entry['value']
            ) );
        } );

        $this->require_change( $changed );
    }

    /**
     * The same for All in One SEO, which keeps the focus keyphrase inside a JSON. Its order and its spaces are the business of
     * whoever writes it, and not every server can read one: PHP judges the row, read again under lock, and the statement asks
     * that the row still hold the JSON that was judged. Of an entry taken out, the row may also be gone. The column and the
     * copies hold the text alone, which the database compares.
     *
     * After a commit on the way, somebody can save that JSON as the statement goes, with the same keyphrase and a new analysis,
     * or with another keyphrase: what the row then holds is judged in its turn, once.
     *
     * AIOSEO 4 has no focus_keyword column: the name is then that of the "absent" row, as in scan_keywords(). An entry without
     * a copy asks about the metadata of no post, and locks none.
     *
     * @return int|bool The answer of wpdb::query(): 0 when the statement had nothing to change, or no reason to go.
     * @throws \RuntimeException When the row could not be read, or the transaction is over.
     */
    private function write_aioseo_log( $entries, $entry, $added )
    {
        global $wpdb;

        $witness = $this->afkw_witness;
        $mark    = $this->afkw_marks['afkw_autokeyword_logs'] ?? '';
        $copies  = (array) ( $entry['aioseo_places']['mirror'] ?? [] );
        $changed = 0;
        for ( $turn = 0; 0 === $changed && $turn < 2; $turn++ ) {
            $rows = array_column( $this->aioseo_rows_locked( $entry['post_id'] ), null, 'id' );
            $row  = $rows[ $entry['row_id'] ] ?? null;
            if ( $added !== ( $entry['value'] === $this->aioseo_focus_keyphrase( $row ) ) ) {
                break;
            }

            // The connection can have been lost as the row was read.
            $this->require_transaction();
            $judged  = null === $row ? '' : $this->afkw_marks[ $entry['row_id'] ];
            $changed = $this->send_text( $wpdb->options, 'option_value', static function () use ( $wpdb, $witness, $mark, $entries, $entry, $added, $copies, $judged ) {
                return $wpdb->query( $wpdb->prepare(
                    "UPDATE {$wpdb->options} AS journal INNER JOIN {$wpdb->options} AS witness ON witness.option_name = %s AND CAST( witness.option_value AS BINARY ) = CAST( CONNECTION_ID() AS BINARY )
                    CROSS JOIN ( SELECT NULL AS focus_keyword ) AS absent
                    SET journal.option_value = %s, journal.autoload = 'no' WHERE journal.option_name = %s AND CONCAT_WS( '-', LENGTH( journal.option_value ), CRC32( journal.option_value ) ) = %s
                    AND %d = ( SELECT COUNT(*) FROM {$wpdb->prefix}aioseo_posts AS held WHERE held.id = %d AND held.post_id = %d
                        AND %d = ( CONCAT_WS( '-', LENGTH( held.keyphrases ), CRC32( held.keyphrases ) ) = %s ) )
                    AND %d = ( SELECT COUNT(*) FROM {$wpdb->prefix}aioseo_posts AS shown WHERE shown.id = %d AND shown.post_id = %d
                        AND CAST( CONVERT( focus_keyword USING utf8mb4 ) AS BINARY ) = CAST( CONVERT( %s USING utf8mb4 ) AS BINARY ) )
                    + ( SELECT COUNT(*) FROM {$wpdb->postmeta} AS copy WHERE copy.post_id = %d AND FIND_IN_SET( copy.meta_id, %s )
                        AND CAST( copy.meta_key AS BINARY ) = CAST( %s AS BINARY )
                        AND CAST( CONVERT( COALESCE( copy.meta_value, '' ) USING utf8mb4 ) AS BINARY ) = CAST( CONVERT( %s USING utf8mb4 ) AS BINARY ) )",
                    $witness,
                    maybe_serialize( $entries ),
                    'afkw_autokeyword_logs',
                    $mark,
                    // One row as it was judged, for an entry added; for an entry taken out, no row that is not.
                    $added ? 1 : 0,
                    $entry['row_id'],
                    $entry['post_id'],
                    $added ? 1 : 0,
                    $judged,
                    $added ? (int) $entry['aioseo_places']['focus_keyword'] + count( $copies ) : 0,
                    $entry['row_id'],
                    $entry['post_id'],
                    $entry['value'],
                    $copies ? $entry['post_id'] : 0,
                    implode( ',', $copies ),
                    '_aioseo_focus_keyword',
                    $entry['value']
                ) );
            } );
        }

        return $changed;
    }

    /**
     * Whether the log, read once the transaction is over, shows its change. The entry holds a random revision: another request
     * cannot have written the same one. Another plugin may complete the log that a page shows, or leave a part of it out: the
     * table alone tells.
     *
     * @return bool|null Null when the log tells nothing, or when the transaction did not write it.
     */
    private function log_shows_change(): ?bool
    {
        if ( null === $this->afkw_logged ) {
            return null;
        }

        list( $entry, $added ) = $this->afkw_logged;
        try {
            $stored = $this->stored_option( 'afkw_autokeyword_logs' );
        } catch ( \Throwable $error ) {
            return null;
        }
        if ( null === $stored ) {
            // A removal began with a log: somebody has since deleted a log that is no longer there.
            return $added ? false : null;
        }

        $entries = maybe_unserialize( $stored );
        if ( ! $this->valid_sync_log( $entries ) ) {
            return null;
        }

        return $added === in_array( $this->log_reference( $entry ), array_map( [ $this, 'log_reference' ], $entries ), true );
    }

    /* ---------------------------------------------------------------------------------------------
     * Coverage counter and waiting list (reads, no lock).
     * ------------------------------------------------------------------------------------------- */

    /**
     * What the coverage counter shows: the posts that are published, of a selected type and not excluded, how many of them
     * have no focus keyword in the active provider, and for how many of these the sync has no title to use, with the first ones.
     *
     * @return array{total: int, missing: int, left_out: int, left_out_ids: int[]}|null null when the database could not be read.
     */
    public function focus_keyword_coverage(): ?array
    {
        $scope = $this->sync_scope();
        if ( null === $scope ) {
            return [ 'total' => 0, 'missing' => 0, 'left_out' => 0, 'left_out_ids' => [] ];
        }

        $scan = $this->scan_keywords( $scope, 0, 0 );
        unset( $scan['posts'] );
        return $scan;
    }

    /** Page only after applying the same title rules as the write. */
    public function missing_focus_keyword_posts( $limit, $offset ): ?array
    {
        $scope = $this->sync_scope();
        if ( null === $scope ) {
            return [];
        }

        $scan = $this->scan_keywords( $scope, max( 0, (int) $offset ), (int) $limit );
        return null === $scan ? null : $scan['posts'];
    }

    /** Keep the first request's upper ID. Earlier changes cannot move a post past the next page. */
    private function waiting_page( $limit, $after, $through ): ?array
    {
        global $wpdb;

        if ( null === $through ) {
            $through = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
            if ( '' !== $wpdb->last_error ) {
                return null;
            }
        }

        $scope = $this->sync_scope();
        if ( null === $scope || $after >= $through ) {
            return [ 'posts' => [], 'through' => (string) $through ];
        }
        $scan = $this->scan_keywords( $scope, 0, $limit, $after, $through );

        return null === $scan ? null : [ 'posts' => $scan['posts'], 'through' => (string) $through ];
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

        return [
            'types'    => $types,
            'excluded' => $this->blacklist() ?: [ 0 ],
            'key'      => $meta_key,
        ];
    }

    /**
     * Scan in ID order, 500 rows at a time. SQL cannot apply the site's
     * sanitize_text_field filters. Count without retaining the full list,
     * or keep only the requested window of eligible posts.
     *
     * AIOSEO 4 has no focus_keyword column. SQL looks for a name in the inner query, then in the outer
     * one: there it finds the NULL of the "absent" row, and one statement serves both versions.
     */
    private function scan_keywords( $scope, $offset, $limit, $last = 0, $through = PHP_INT_MAX ): ?array
    {
        global $wpdb;

        $aioseo = $this->uses_aioseo_focus_keyword_storage();
        if ( $aioseo && null === $this->aioseo_has_focus_keyword_column() ) {
            // The title that AIOSEO keeps depends on it: see storable_value().
            return null;
        }

        $scan = [ 'total' => 0, 'missing' => 0, 'left_out' => 0, 'left_out_ids' => [], 'posts' => [] ];

        do {
            if ( ! $aioseo ) {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID AS post_id, p.post_title AS post_title, p.post_type AS post_type, NOT EXISTS (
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
                    AND p.ID NOT IN (" . implode( ', ', array_fill( 0, count( $scope['excluded'] ), '%d' ) ) . ")
                    AND p.ID > %d
                    ORDER BY p.ID ASC
                    LIMIT 500",
                    array_merge( [ $scope['key'], $scope['key'] ], $scope['types'], $scope['excluded'], [ $last ] )
                ), ARRAY_A );
            } else {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.ID AS post_id, p.post_title AS post_title, p.post_type AS post_type, ap.id AS id, ap.keyphrases AS keyphrases,
                        ( SELECT focus_keyword FROM {$wpdb->prefix}aioseo_posts kept WHERE kept.id = ap.id ) AS focus_keyword
                    FROM {$wpdb->posts} p
                    CROSS JOIN ( SELECT NULL AS focus_keyword ) absent
                    LEFT JOIN {$wpdb->prefix}aioseo_posts ap
                    ON ap.id = ( SELECT MIN( ap2.id ) FROM {$wpdb->prefix}aioseo_posts ap2 WHERE ap2.post_id = p.ID )
                    WHERE p.post_type IN (" . implode( ', ', array_fill( 0, count( $scope['types'] ), '%s' ) ) . ")
                    AND p.post_status = 'publish'
                    AND p.ID NOT IN (" . implode( ', ', array_fill( 0, count( $scope['excluded'] ), '%d' ) ) . ")
                    AND p.ID > %d
                    ORDER BY p.ID ASC
                    LIMIT 500",
                    array_merge( $scope['types'], $scope['excluded'], [ $last ] )
                ), ARRAY_A );
            }

            if ( '' !== $wpdb->last_error ) {
                return null;
            }

            foreach ( $rows as $row ) {
                $last = (int) $row['post_id'];
                if ( $last > $through ) {
                    return $scan;
                }

                $scan['total']++;
                $missing = $aioseo ? '' === $this->aioseo_effective_focus_keyword( $row ) : (bool) $row['missing'];
                if ( ! $missing ) {
                    continue;
                }

                $scan['missing']++;
                try {
                    if ( '' === $this->storable_value( $this->title_text( $row['post_title'] ), $row['post_type'] ) ) {
                        // The sync cannot fill it: it is not listed, and the settings page says so, naming the first ones.
                        $scan['left_out']++;
                        if ( $scan['left_out'] <= 10 ) {
                            $scan['left_out_ids'][] = $last;
                        }
                        continue;
                    }
                } catch ( \RuntimeException $error ) {
                    return null;
                }

                if ( $limit > 0 && $scan['missing'] - $scan['left_out'] > $offset ) {
                    // A failed WordPress read must fail the page, never produce a partial list.
                    $post = get_post( $last );
                    if ( ! $post ) {
                        return null;
                    }
                    // The object cache can still hold an older title. Show the one the scan just judged.
                    $scan['posts'][] = [ 'ID' => (string) $last, 'post_title' => $this->decoded_title( $row['post_title'] ) ];
                    if ( count( $scan['posts'] ) === $limit ) {
                        return $scan;
                    }
                }
            }
        } while ( 500 === count( $rows ) );

        return $scan;
    }

    /**
     * The IDs of the posts of the Black List.
     *
     * @return int[]
    */
    public function blacklist(): array
    {
        return $this->excluded_posts( Option::check('blacklist') ? Option::get('blacklist') : [] );
    }

    /**
     * The IDs that a value of the Black List holds. The settings page stores them as a text, "71,72"; a tool that writes the
     * settings itself may store a list.
     *
     * @param mixed $blacklist Value of the setting.
     * @return int[]
     */
    private function excluded_posts( $blacklist ): array
    {
        $ids = is_array( $blacklist ) ? array_filter( $blacklist, 'is_scalar' ) : explode( ',', (string) $blacklist );

        return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
    }

    /**
     * The posts of a list as the settings page offers them: the ID and the title. A post whose title shows nothing, or that no
     * longer exists, goes by its number.
     *
     * @param array $ids
     * @param boolean $type Whether to add the type of the post, its status while it is not published, and its number, by which
     *                      the messages of the plugin name it: the field then finds it, and two posts can have the same title.
     * @return array $list
    */
    public function get_items($ids, $type = false)
    {
        $list = [];
        // One by one, WordPress would send a query for each post, and keep them all: the texts of thousands of posts fill the memory.
        foreach ( array_chunk( $ids, 100 ) as $group ) {
            // Those of the group before leave it first.
            $posts = [];
            $posts = $this->read_posts( $group );
            foreach ( $group as $id ) {
                // On its own: a post that is gone, or whose type or status nobody registers any more.
                $post  = $posts[ $id ] ?? get_post( $id );
                $title = $post ? html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
                $blank = $this->shows_nothing( $title );
                $about = '';
                if ( $post && $type === true ) {
                    // A media file has the status "inherit": nothing to tell.
                    $status = get_post_status_object( $post->post_status );
                    $about  = implode( ', ', array_filter( [ $this->post_type( $post ), $status && ! in_array( $status->name, [ 'publish', 'inherit' ], true ) ? $status->label : '', $blank ? '' : '#' . $id ] ) );
                }

                $label = ( $blank ? '#' . $id : $title ) . ( '' === $about ? '' : ' (' . $about . ')' );
                // Before its version 6.9, WordPress prints the data of a script with its tags: after "<!--" and "<script>", a browser
                // would read the end of that script as a part of it, and never run the one of the page.
                $list[] = [
                    'value' => $id,
                    'label' => str_replace( '<!--', '<! --', $label ),
                ];
            }
        }

        return $list;
    }

    /**
     * Reads posts in the database, without the cache of the site: a persistent one would give each post, and keep it in memory
     * for the whole request.
     *
     * @param int[] $ids
     * @return array The posts by ID.
     */
    private function read_posts( array $ids ): array
    {
        // With a persistent cache, WordPress reads the IDs, then takes each post there, whatever the arguments say.
        $whole = static function () {
            return false;
        };
        add_filter( 'split_the_query', $whole, PHP_INT_MAX );
        $posts = get_posts( [
            'post__in' => $ids,
            // The plugin that registers a selected type can be inactive.
            'post_type' => array_merge( get_post_types(), array_filter( Option::check('post_types') ? (array) Option::get('post_types') : [], 'is_scalar' ) ),
            'post_status' => get_post_stati(),
            'orderby' => 'none',
            'numberposts' => -1,
            'cache_results' => false,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ] );
        remove_filter( 'split_the_query', $whole, PHP_INT_MAX );

        // Another plugin can have every query give the numbers only: they are not posts, and their places in the list name nothing.
        return array_column( array_filter( $posts, 'is_object' ), null, 'ID' );
    }

    /**
     * Get post type label from post type object
     *
     * @param int|\WP_Post $post_id
     * @return string The name of the type itself once the plugin that registered it is gone, '' without a post.
    */
    public function post_type($post_id)
    {
        $post_type = (string) get_post_type( $post_id );
        $post_type_obj = get_post_type_object( $post_type );
        return $post_type_obj ? $post_type_obj->labels->singular_name : $post_type;
    }

}
