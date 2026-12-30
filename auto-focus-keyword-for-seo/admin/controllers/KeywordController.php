<?php
namespace Pagup\AutoFocusKeyword\Controllers;

use \Pagup\AutoFocusKeyword\Traits\Helpers;

/** Each request of the page comes with its nonce, which lasts a day at most and ends with the session of the person. */
class KeywordController
{
	use Helpers;
	
	/**
     * Ajax request to bulk fetch items (sync request)
    */
    public function bulk_fetch() {
    
        if ( check_ajax_referer( 'autokeywords', 'nonce', false ) == false ) {
            wp_send_json_error( __( 'This page has expired. Reload it before trying again.', 'auto-focus-keyword-for-seo' ), 401 );
            wp_die();
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error( "Unauthorized user", 403 );
            wp_die();
        }
    
        $page = isset( $_POST['page'] ) ? absint( wp_unslash( $_POST['page'] ) ) : 0;
        $totalPages = isset( $_POST['totalPages'] ) ? absint( wp_unslash( $_POST['totalPages'] ) ) : 0;
        $batchSize = isset( $_POST['batchSize'] ) ? absint( wp_unslash( $_POST['batchSize'] ) ) : 0; // Set the batch size
        $offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0; // Calculate the offset

        if ( $totalPages <= 0 || $batchSize <= 0 ) {
            wp_send_json_error( "Invalid sync batch", 400 );
            wp_die();
        }
    
        if ( $this->meta_key() === '') {
            wp_send_json_error("It seems Yoast SEO, Rank Math SEO, SEOPress, or All in One SEO plugin is not activated");
            wp_die();
        }
    
        // An open page from a previous version still sends its offset.
        if ( isset( $_POST['after'] ) ) {
            $after   = absint( wp_unslash( $_POST['after'] ) );
            $through = isset( $_POST['through'] ) ? absint( wp_unslash( $_POST['through'] ) ) : null;
            $batch   = $this->waiting_page( $batchSize, $after, $through );
        } else {
            $posts = $this->missing_focus_keyword_posts( $batchSize, $offset );
            $batch = null === $posts ? null : [ 'posts' => $posts ];
        }

        if ( null === $batch ) {
            // A failed read is not an empty list: the sync must not believe that nothing is missing.
            wp_send_json_error( __( 'The waiting list could not be read. Fetch the items again.', 'auto-focus-keyword-for-seo' ) );
            wp_die();
        }

        $batch['progress'] = min( 100, ( $page / $totalPages ) * 100 );
        wp_send_json_success( $batch );
    
        wp_die();
    
    }
        
    /**
     * Ajax request to bulk add items to post meta
     *
     * The waiting list only names the post: its title, type, status, exclusion and focus keyword
     * are read again here, locked, and the focus keyword is filled only while it is still empty.
     * The log entry is written in the same database transaction as the keyword.
*/

    public function bulk_add() {
        $place = $this->where_now();
        $this->check_ajax_write( $place, check_ajax_referer( 'autokeywords', 'nonce', false ) );
        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
        $key = $this->meta_key();
        $this->check_ajax_site( $place );
        if ( '' === $key ) {
            wp_send_json_error("It seems Yoast SEO, Rank Math SEO, SEOPress, or All in One SEO plugin is not activated");
            wp_die();
        }
    
        $result = $this->sync_focus_keyword( $post_id );
        $label = $result['title'] !== '' ? $result['title'] : "Post with ID {$post_id}";
    
        if ( $result['status'] === 'written' ) {
            $message = $result['value'] . " successfully added as focus keyword.";
            if ( 'cache' === $result['warning'] ) {
                $message .= ' ' . __( 'The change was saved, but the cache could not be refreshed. Reload the page.', 'auto-focus-keyword-for-seo' );
            }
            wp_send_json_success( $message . $this->refusal_meanwhile( $result ) );
        } elseif ( $result['status'] === 'skipped' ) {
            // Nothing was written: the batch goes on and the sync logs stay as they are.
            wp_send_json_success($label . " skipped: " . $this->skip_reason( $result['reason'] ) . $this->refusal_meanwhile( $result ));
        } elseif ( 'uncertain' === $result['reason'] ) {
            wp_send_json_error( [ 'outcome' => 'uncertain', 'message' => $this->uncertain_message() . $this->of_post( $post_id, $result ) ] );
        } elseif ( $result['reason'] === 'engine' ) {
            wp_send_json_error( $label . " failed to add as focus keyword: the database tables do not support transactions (InnoDB is required), so nothing was written." . $this->refusal( $result ) );
        } else {
            wp_send_json_error( __( 'The keyword could not be saved.', 'auto-focus-keyword-for-seo' ) . $this->of_post( $post_id, $result ) );
        }

        wp_die();
    }

    /**
     * Why a post of the waiting list was left as it is.
     *
     * @param string $reason Reason code from sync_focus_keyword().
     * @return string
     */
    private function skip_reason( $reason ) {
        $reasons = array(
            'missing'  => 'it no longer exists.',
            'type'     => 'its post type is no longer selected.',
            'status'   => 'it is no longer published.',
            'excluded' => 'it is now in the black list.',
            'title'    => 'it has no title that can be used as a focus keyword.',
            'present'  => 'it already has a focus keyword.',
            'changed'  => 'the post or keyword changed during sync.',
            'logged'   => __( 'Review the existing entry for this SEO plugin in Sync Logs.', 'auto-focus-keyword-for-seo' ),
            'conflict' => __( 'A stored keyword differs from the value shown by the SEO plugin. Review it before syncing.', 'auto-focus-keyword-for-seo' ),
            'busy'     => 'another sync of this post was running.',
        );

        return isset( $reasons[ $reason ] ) ? $reasons[ $reason ] : 'it no longer qualifies.';
    }

    private function uncertain_message(): string {
        return __( 'The database did not confirm the result. Check the keyword and the sync log before retrying.', 'auto-focus-keyword-for-seo' );
    }

    /** The database's own message, when it gave one: the sync log does not record failures. */
    private function refusal( $result ): string {
        $detail = $result['detail'] ?? '';
        return '' !== $detail ? ' (' . $detail . ')' : '';
    }

    /** The post of a failure, for a page that has sent many of them, and the database's own message. */
    private function of_post( $post_id, $result ): string {
        $detail = $result['detail'] ?? '';
        return ' (#' . $post_id . ( '' !== $detail ? ': ' . $detail : '' ) . ')';
    }

    /** The answer stands, but the database refused a statement of another plugin that took part in the sync. */
    private function refusal_meanwhile( $result ): string {
        $detail = $result['detail'] ?? '';
        return '' !== $detail ? ' The database refused a statement of another plugin meanwhile: ' . $detail : '';
    }

    /** A hook can move the request before the transaction takes its own snapshot of the site. */
    private function check_ajax_site( array $place ): void {
        if ( $place !== $this->where_now() ) {
            $this->back_to( $place );
            wp_send_json_error( __( 'This page has expired. Reload it before trying again.', 'auto-focus-keyword-for-seo' ), 401 );
            wp_die();
        }
    }

    private function check_ajax_write( array $place, $nonce ): void {
        $this->check_ajax_site( $place );
        if ( ! $nonce ) {
            wp_send_json_error( __( 'This page has expired. Reload it before trying again.', 'auto-focus-keyword-for-seo' ), 401 );
            wp_die();
        }
        $allowed = current_user_can( 'manage_options' );
        $this->check_ajax_site( $place );
        if ( ! $allowed ) {
            wp_send_json_error( "Unauthorized user", 403 );
            wp_die();
        }
    }

    /** A removal succeeds only if the logged locations and the reader agree before commit. */
    public function delete_item() {
        $place = $this->where_now();
        $this->check_ajax_write( $place, check_ajax_referer( 'autokeywords', 'nonce', false ) );
        $id        = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
        $provider  = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
        $this->check_ajax_site( $place );
        $reference = isset( $_POST['reference'] ) ? sanitize_text_field( wp_unslash( $_POST['reference'] ) ) : '';
        $this->check_ajax_site( $place );

        if ( ! $id || isset( $_POST['provider'] ) !== isset( $_POST['reference'] ) || ( isset( $_POST['reference'] ) && ! preg_match( '/^[a-f0-9]{64}$/D', $reference ) )
            || ( isset( $_POST['provider'] ) && ! in_array( $provider, [ 'yoast', 'rankmath', 'seopress', 'aioseo' ], true ) ) ) {
            wp_send_json_error( __( 'This sync entry cannot be verified. The log was kept.', 'auto-focus-keyword-for-seo' ) );
            wp_die();
        }

        $removal = $this->remove_logged_keyword( $id, $provider, $reference );
        $outcome = $removal['outcome'];
        if ( 'removed' !== $outcome ) {
            $message = __( 'The keyword or its source could not be verified. The log was kept for review.', 'auto-focus-keyword-for-seo' );
            if ( 'missing' === $outcome ) {
                $message = __( 'This sync entry no longer exists. Reload the page.', 'auto-focus-keyword-for-seo' );
            } elseif ( 'uncertain' === $outcome ) {
                $message = $this->uncertain_message();
            } elseif ( 'engine' === $outcome ) {
                $message = __( 'This operation requires InnoDB. The sync log was kept.', 'auto-focus-keyword-for-seo' );
            } elseif ( 'failed' === $outcome || 'busy' === $outcome ) {
                $message = __( 'The focus keyword could not be removed. The sync log was kept.', 'auto-focus-keyword-for-seo' );
            }
            wp_send_json_error( [ 'id' => $id, 'removed' => false, 'outcome' => $outcome, 'message' => $message . $this->of_post( $id, $removal ) ] );
            wp_die();
        }

        $entry = $removal['entry'];
        wp_send_json_success( [
            'id'            => $id,
            'provider'      => $entry['provider'],
            'reference'     => $this->log_reference( $entry ),
            'message'       => "Item with ID {$id} has been successfully deleted.",
            'focus_keyword' => $removal['visible'],
            'post_title'    => $entry['post_title'] ?? $entry['value'],
            'removed'       => true,
            'outcome'       => $outcome,
            'warning'       => 'cache' === ( $removal['warning'] ?? '' )
                ? __( 'The change was saved, but the cache could not be refreshed. Reload the page.', 'auto-focus-keyword-for-seo' ) : '',
            // Shown beside the entries that remain. Unlike the warning, it does not stop a bulk removal.
            'notice'        => ltrim( $this->refusal_meanwhile( $removal ) ),
        ] );
        wp_die();
    }

    /** Ajax request: what is left to fill, for a page that was printed before a sync. */
    public function coverage()
    {
        if ( check_ajax_referer( 'autokeywords', 'nonce', false ) == false ) {
            wp_send_json_error( __( 'This page has expired. Reload it before trying again.', 'auto-focus-keyword-for-seo' ), 401 );
            wp_die();
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error( "Unauthorized user", 403 );
            wp_die();
        }

        wp_send_json_success( ( new SettingsController() )->get_focus_keyword_coverage() );
        wp_die();
    }

    /** An option filter can switch sites just before WordPress chooses the table for the date. */
    private function save_sync_date( array $place, string $date ): bool
    {
        $name = 'afkw_autokeyword_sync';
        if ( ! is_multisite() ) {
            return update_option( $name, $date ) || $date === get_option( $name );
        }

        // Only guard this call's own statements. A callback may legitimately save its own options elsewhere.
        $depth = $this->hook_depth() + 1;
        $guard = function ( $sql ) use ( $place, $depth ) {
            return $place[0] !== $this->tables_now() && $depth === $this->hook_depth() ? '' : $sql;
        };
        add_filter( 'query', $guard, PHP_INT_MIN );
        try {
            $saved = update_option( $name, $date );
            return $place === $this->where_now() && ( $saved || $date === get_option( $name ) )
                && $place === $this->where_now();
        } finally {
            remove_filter( 'query', $guard, PHP_INT_MIN );
            $this->back_to( $place );
        }
    }

    /** Ajax request to update the sync date. */
    public function sync_date()
    {
        $place = $this->where_now();
        $this->check_ajax_write( $place, check_ajax_referer( 'autokeywords', 'nonce', false ) );
        $all_done = isset( $_POST['alldone'] ) ? sanitize_text_field( wp_unslash( $_POST['alldone'] ) ) : '';
        $this->check_ajax_site( $place );

        if ( ! empty( $all_done ) ) {
            $date = current_time( 'mysql' );
            $this->check_ajax_site( $place );
            if ( $this->save_sync_date( $place, $date ) ) {
                wp_send_json_success( $this->last_synced() );
            }
        }

        wp_send_json_error( __( 'The last sync date could not be saved.', 'auto-focus-keyword-for-seo' ) );
    }

}
