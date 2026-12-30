<?php

namespace Pagup\AutoFocusKeyword\Controllers;

use \Pagup\AutoFocusKeyword\Core\Option;
use \Pagup\AutoFocusKeyword\Core\Plugin;
use \Pagup\AutoFocusKeyword\Core\Request;
use \Pagup\AutoFocusKeyword\Traits\Helpers;

class SettingsController 
{
    use Helpers;

    public $batch_size = 20;

    public function add_settings()
    {
        add_menu_page (
			__( 'Auto Focus Keyword', 'auto-focus-keyword-for-seo' ),
			__( 'Auto Focus Keyword','auto-focus-keyword-for-seo' ),
			'manage_options',
			AFKW_NAME,
			array( &$this, 'page' ),
			'dashicons-yes-alt'
		);
    }

    public function page()
    {
        $safe = [ "allow", "settings", "logs", "faq" ];
        $updated = "";
        $place = $this->where_now();
        $stored = Option::form( $revision );
        $blacklist = is_array( $stored ) ? ( $stored['blacklist'] ?? '' ) : '';
        $saved = null;

        if (isset($_POST['update'])) {
            // check if user is authorised
            if ( function_exists( 'current_user_can' ) && !current_user_can( 'manage_options' ) ) {
                die( 'Sorry, not allowed...' );
            }
        
            check_admin_referer( 'afkw__settings', 'afkw__nonce' );

            // The checkboxes submit post_types[] in order. A malformed list is not an empty selection.
            $post_types = [];
            $valid_types = true;
            if ( isset( $_POST['post_types'] ) && is_array( $_POST['post_types'] ) ) {
                $count = count( $_POST['post_types'] );
                for ( $i = 0; $i < $count; $i++ ) {
                    if ( ! isset( $_POST['post_types'][ $i ] ) || ! is_string( $_POST['post_types'][ $i ] ) ) {
                        $valid_types = false;
                        break;
                    }
                    $post_types[] = sanitize_key( wp_unslash( $_POST['post_types'][ $i ] ) );
                }
                $post_types = Option::types( $post_types );
            }

            // A comma-separated list of post IDs from a hidden input, on one line: sanitize_text_field()
            // keeps it whole and exists on every WordPress version the plugin supports. A request that
            // comes without that field leaves the list as it is.
            $has_list = isset( $_POST['blacklist'] ) && is_string( $_POST['blacklist'] );
            if ( $has_list ) {
                $blacklist = sanitize_text_field( wp_unslash( $_POST['blacklist'] ) );
            }

            $disable_auto_sync = isset( $_POST['disable_auto_sync'] )
                ? Request::safe( sanitize_key( wp_unslash( $_POST['disable_auto_sync'] ) ), $safe )
                : null;

            $remove_settings = isset( $_POST['remove_settings'] )
                ? Request::safe( sanitize_key( wp_unslash( $_POST['remove_settings'] ) ), $safe )
                : null;
        
            $options = [
                'post_types' => $post_types,
                'blacklist' => implode( ',', $this->excluded_posts( $blacklist ) ),
                'disable_auto_sync' => $disable_auto_sync,
                'remove_settings' => $remove_settings,
            ];

            $submitted = isset( $_POST['afkw_revision'] ) && is_string( $_POST['afkw_revision'] )
                ? sanitize_key( wp_unslash( $_POST['afkw_revision'] ) ) : '';
            // A missing field retains the value read by WordPress. A stale cache must never supply a different value.
            // Identical options on two sites also have the same revision. A form filter may have switched sites.
            try {
                $saved = $valid_types && '' !== $revision && ( $has_list || $revision === $submitted )
                    && $place === $this->where_now() && Option::save( $options, $submitted );
            } finally {
                $this->back_to( $place );
            }
            $stored = Option::form( $revision );

            $updated = '<div class="afkw-alert afkw-' . ( $saved ? 'success' : 'error' ) . '" style="display: block; width: 100%;margin: 20px 0 0;"><strong>'
                . ( $saved ? esc_html__( 'Settings saved.', 'auto-focus-keyword-for-seo' ) : esc_html__( 'The settings could not be saved.', 'auto-focus-keyword-for-seo' ) )
                . '</strong></div>';
        }

        // Older versions allowed free text. Numbers at the start of an entry still identify a post.
        $no_posts = is_string( $blacklist ) ? array_filter( array_map( 'trim', explode( ',', $blacklist ) ), static function ( $entry ) {
            return '' !== $entry && '0' !== $entry && 0 === (int) $entry;
        } ) : [];
        if ( $no_posts ) {
            $updated .= '<div class="afkw-alert afkw-note" style="display: block; width: 100%;margin: 20px 0 0;"><strong>' . esc_html( sprintf(
                /* translators: %s: what was typed in the Black List: titles or addresses, separated by commas. */
                __( 'These Black List entries are not posts, so they exclude nothing: %s. Choose the posts in the list, then save the settings.', 'auto-focus-keyword-for-seo' ),
                implode( ', ', $no_posts )
            ) ) . '</strong></div>';
        }

        // Every editable field and the revision must describe the same snapshot, even if a second tab saves meanwhile.
        $options = is_array( $stored ) ? $stored : Option::START;
        $chosen = Option::types( $options['post_types'] ?? [] );

        //Set active class for navigation tabs
        $active_tab = ( isset( $_GET['tab'] ) && in_array( $_GET['tab'], $safe ) ? sanitize_key($_GET['tab']) : 'settings' );

        $get_pro = sprintf(
            wp_kses(
                /* translators: %s: URL of the pricing page. */
                __( '<a href="%s">Get Pro version</a> to enable', 'auto-focus-keyword-for-seo' ),
                array(  'a' => array( 'href' => array(), 'target' => array() ) )
            ),
            esc_url( 'admin.php?page='.AFKW_NAME.'-pricing' )
        );

        $focus_keyword_coverage = $this->get_focus_keyword_coverage();
        $total_items_require_sync = [
            'pages' => (int) $focus_keyword_coverage['pages'],
            'items' => (int) $focus_keyword_coverage['missing'] - (int) $focus_keyword_coverage['left_out'],
        ];
        $nonce = wp_create_nonce( 'autokeywords' );

        $log_problem = '';
        $sync_logs = 'logs' === $active_tab ? $this->sync_log_for_display( $log_problem ) : [];

        if ( $sync_logs ) {
            usort($sync_logs, function($a, $b) {
                return ( $b['updated_at'] ?? 0 ) <=> ( $a['updated_at'] ?? 0 );
            });
            $names = [ 'yoast' => 'Yoast SEO', 'rankmath' => 'Rank Math', 'seopress' => 'SEOPress', 'aioseo' => 'All in One SEO' ];
            $active = $this->focus_keyword_provider_id();
            $format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
            foreach ( $sync_logs as $index => $entry ) {
                $source = isset( $entry['provider'] ) && is_string( $entry['provider'] ) ? $entry['provider'] : '';
                $sync_logs[ $index ]['date'] = ! empty( $entry['updated_at'] ) ? date_i18n( $format, (int) $entry['updated_at'] ) : '';
                $sync_logs[ $index ]['reference'] = $this->log_reference( $entry );
                $sync_logs[ $index ]['source'] = $names[ $source ] ?? __( 'Unknown source', 'auto-focus-keyword-for-seo' );
                $sync_logs[ $index ]['removable'] = '' !== $active && $source === $active && isset( $entry['value'] )
                    && ( 'aioseo' === $source ? isset( $entry['row_id'], $entry['aioseo_places'] ) : isset( $entry['meta_id'], $entry['meta_created'] ) );
            }
        }

        // The posts that the Black List can hold: the unpublished ones too, as the editor save fills them in Pro, whatever the
        // status that another plugin gave them. The field drops whatever it is not offered: the posts of the list are there in
        // any case, in the trash or of another type.
        $allowed_post_types = $this->selected_post_types( $chosen );
        $excluded = $this->excluded_posts( $options['blacklist'] ?? [] );
        $offered = [];
        // An empty type list makes WP_Query fall back to ordinary posts.
        if ( $allowed_post_types ) {
            $query = new \WP_Query();
            $results = $query->query( [
                'post_type' => $allowed_post_types,
                'post_status' => array_diff( get_post_stati(), [ 'auto-draft', 'trash' ] ),
                'orderby' => 'title',
                'order' => 'ASC',
                'fields' => 'ids',
                'posts_per_page' => -1,
                'no_found_rows' => true,
                'ignore_sticky_posts' => true,
            ] );
            // pre_get_posts can ask for whole posts, or key the parent IDs by the IDs we need.
            $offered = 'id=>parent' === $query->get( 'fields' ) ? array_keys( $results ) : array_map( static function ( $post ) {
                return is_object( $post ) ? $post->ID : $post;
            }, $results );
            unset( $query, $results );
        }
        $posts = $this->get_items( array_unique( array_merge( $offered, $excluded ) ), true);

        wp_localize_script( 'afkw__script', 'data', array(
            'total_pages_and_items' => $total_items_require_sync,
            'batch_size' => $this->batch_size,
            'syncDate' => $this->last_synced(),
            'sync_logs' => $sync_logs,
            'posts' => $posts,
            'blacklist' => $excluded,
            'settings_failed' => false === $saved,
            'focus_keyword_coverage' => $focus_keyword_coverage,
            'messages' => [
                'empty'   => __( 'No items were returned. Reload the page to refresh the count.', 'auto-focus-keyword-for-seo' ),
                'failed'  => __( 'The request failed. Check the result before retrying.', 'auto-focus-keyword-for-seo' ),
                'expired' => __( 'This page has expired. Reload it before trying again.', 'auto-focus-keyword-for-seo' ),
                'unsaved' => __( 'Save your settings and check the confirmation before fetching or syncing items.', 'auto-focus-keyword-for-seo' ),
                'confirm' => __( 'Remove the selected keywords and their sync entries?', 'auto-focus-keyword-for-seo' ),
            ],
            'nonce' => $nonce,
        ));

        $post_types = $this->cpts( ['attachment'], true );
        $supported_seo_plugin = $this->meta_key() !== '';
        
        if( $active_tab == 'settings' ) {

            $excluded = implode( ',', $excluded );

            return Plugin::view('settings', compact('active_tab', 'updated', 'options', 'chosen', 'revision', 'excluded', 'total_items_require_sync', 'post_types', 'get_pro', 'supported_seo_plugin'));

        }

        if ( $active_tab == 'logs' ) {

            return Plugin::view( 'logs', compact( 'active_tab', 'log_problem' ) );

        }

        if ( $active_tab == 'faq' ) {

            return Plugin::view("faq", compact('active_tab'));

        }
    }

    public function get_total_pages_and_items(): array
    {
        $coverage = $this->get_focus_keyword_coverage();

        return [
            'pages' => (int) $coverage['pages'],
            'items' => (int) $coverage['missing'] - (int) $coverage['left_out'],
        ];
    }

    public function get_focus_keyword_coverage(): array
    {
        $meta_key = $this->meta_key();
        $provider = $this->focus_keyword_provider();

        if ( $meta_key === '') {
            return [
                'pages' => (int) 0,
                'total' => (int) 0,
                'covered' => (int) 0,
                'missing' => (int) 0,
                'left_out' => (int) 0,
                'left_out_ids' => [],
                'coverage_percent' => (int) 0,
                'seo_plugin' => '',
                'supported' => false,
            ];
        }

        if ( empty( $this->allowed_post_types() ) ) {
            return [
                'pages' => (int) 0,
                'total' => (int) 0,
                'covered' => (int) 0,
                'missing' => (int) 0,
                'left_out' => (int) 0,
                'left_out_ids' => [],
                'coverage_percent' => (int) 0,
                'seo_plugin' => $provider,
                'supported' => true,
            ];
        }

        // Same definition as the waiting list and the write path. A post whose title the sync cannot use is not listed: it is
        // counted apart, and the page says so.
        $coverage = $this->focus_keyword_coverage();

        if ( null === $coverage ) {
            // The storage could not be read: nothing is claimed as covered, nothing is offered to sync.
            return [
                'pages' => (int) 0,
                'total' => (int) 0,
                'covered' => (int) 0,
                'missing' => (int) 0,
                'left_out' => (int) 0,
                'left_out_ids' => [],
                'coverage_percent' => (int) 0,
                'seo_plugin' => $provider,
                'supported' => true,
                'unreadable' => true,
            ];
        }

        $total = (int) $coverage['total'];
        $missing = (int) $coverage['missing'];
        $left_out = (int) $coverage['left_out'];
        $covered = max( 0, $total - $missing );
        // 100 only when none is missing: 999 items of 1,000 are not all of them.
        $coverage_percent = $total > 0 ? min( $missing > 0 ? 99 : 100, (int) round( ( $covered / $total ) * 100 ) ) : 100;
        $totalPages = ceil( ( $missing - $left_out ) / $this->batch_size ); // Calculate the total number of pages

        return [
            'pages' => (int) $totalPages,
            'total' => (int) $total,
            'covered' => (int) $covered,
            'missing' => (int) $missing,
            'left_out' => (int) $left_out,
            'left_out_ids' => $coverage['left_out_ids'],
            'coverage_percent' => (int) $coverage_percent,
            'seo_plugin' => $provider,
            'supported' => true,
        ];
    }
}
