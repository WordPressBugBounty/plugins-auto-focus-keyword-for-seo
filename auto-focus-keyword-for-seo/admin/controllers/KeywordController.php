<?php
namespace Pagup\AutoFocusKeyword\Controllers;

use \Pagup\AutoFocusKeyword\Traits\Helpers;

class KeywordController
{
	use Helpers;
	
	/**
     * Ajax request to bulk fetch items (sync request)
    */
    public function bulk_fetch() {
    
        if ( check_ajax_referer( 'autokeywords', 'nonce', false ) == false ) {
            wp_send_json_error( "Invalid nonce", 401 );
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
    
        // Same reading of the provider storage as the coverage counter and the write path.
        $posts = $this->missing_focus_keyword_posts( $batchSize, $offset );

        if ( null === $posts ) {
            // A failed read is not an empty list: the sync must not believe that nothing is missing.
            wp_send_json_error( __( 'The waiting list could not be read. Fetch the items again.', 'auto-focus-keyword-for-seo' ) );
            wp_die();
        }

        $progress = ($page / $totalPages) * 100; // Calculate the progress percentage
    
        wp_send_json_success([
            'posts' => $posts,
            'progress' => $progress
        ]);
    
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

        // check the nonce
        if ( check_ajax_referer( 'autokeywords', 'nonce', false ) == false ) {
            wp_send_json_error( "Invalid nonce", 401 );
            wp_die();
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error( "Unauthorized user", 403 );
            wp_die();
        }
    
        $post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
    
        if ( $this->meta_key() === '') {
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
            wp_send_json_success( $message );
        } elseif ( $result['status'] === 'skipped' ) {
            // Nothing was written: the batch goes on and the sync logs stay as they are.
            wp_send_json_success($label . " skipped: " . $this->skip_reason( $result['reason'] ));
        } elseif ( 'uncertain' === $result['reason'] ) {
            wp_send_json_error( [ 'outcome' => 'uncertain', 'message' => $this->uncertain_message() ] );
        } elseif ( $result['reason'] === 'engine' ) {
            wp_send_json_error($label . " failed to add as focus keyword: the database tables do not support transactions (InnoDB is required), so nothing was written.");
        } else {
            wp_send_json_error( __( 'The keyword could not be saved. Check the sync log.', 'auto-focus-keyword-for-seo' ) . ' (#' . $post_id . ')' );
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
            'title'    => 'it has no title.',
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

    /** A removal succeeds only if the logged locations and the reader agree before commit. */
    public function delete_item() {
        // check the nonce
        if (check_ajax_referer('autokeywords', 'nonce', false) == false) {
            wp_send_json_error("Invalid nonce", 401);
            wp_die();
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error( "Unauthorized user", 403 );
            wp_die();
        }

        $id        = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
        $provider  = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
        $reference = isset( $_POST['reference'] ) ? sanitize_text_field( wp_unslash( $_POST['reference'] ) ) : '';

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
            wp_send_json_error( [ 'id' => $id, 'removed' => false, 'outcome' => $outcome, 'message' => $message ] );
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
        ] );
        wp_die();
    }

    /**
     * Ajax request to update Sync Date option & Delete transient cache
    */
    public function sync_date()
    {
        if ( check_ajax_referer( 'autokeywords', 'nonce', false ) == false ) {
            wp_send_json_error( "Invalid nonce", 401 );
            wp_die();
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error( "Unauthorized user", 403 );
            wp_die();
        }

        $all_done = isset( $_POST['alldone'] ) ? sanitize_text_field( wp_unslash( $_POST['alldone'] ) ) : '';

        if ( ! empty( $all_done ) ) {
            $date = current_time( 'F d, Y h:i:sa' );
            if ( update_option( 'afkw_autokeyword_sync', $date ) || $date === get_option( 'afkw_autokeyword_sync' ) ) {
                wp_send_json_success( $date );
            }
        }

        wp_send_json_error( __( 'The last sync date could not be saved.', 'auto-focus-keyword-for-seo' ) );
    }

}
