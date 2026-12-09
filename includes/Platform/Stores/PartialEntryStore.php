<?php
/**
 * Partial entry store
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Stores;

use WeDevs\Wpuf\Platform\Models\PartialEntry;

/**
 * Half-filled forms (wpuf-pro#2057), kept as the non-public `wpuf_partial`
 * post type: post_parent = form, post_author = user (0 for a guest), meta
 * `_wpuf_progress_values` / `_step` / `_expires` and, for a guest, the HMAC of
 * their cookie token in `_wpuf_progress_token` (never the token itself).
 *
 * @since WPUF_SINCE
 */
class PartialEntryStore {

    const TYPE = 'wpuf_partial';

    /**
     * Register the post type (init).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public static function register_type() {
        register_post_type(
            self::TYPE,
            [
                'public'       => false,
                'show_ui'      => false,
                'show_in_menu' => false,
                'show_in_rest' => false,
                'rewrite'      => false,
                'query_var'    => false,
                // A deleted user's half-filled forms go with them.
                'supports'         => [ 'author' ],
                'delete_with_user' => true,
            ]
        );
    }

    /**
     * The visitor's entry of a form: by user id, or for a guest by token hash.
     *
     * @since WPUF_SINCE
     *
     * @param int    $form_id Form id
     * @param int    $user_id User id (0 for a guest)
     * @param string $token   Guest token hash ('' for a user)
     *
     * @return PartialEntry|null
     */
    public function find( $form_id, $user_id, $token ) {
        $args = [
            'post_type'      => self::TYPE,
            'post_status'    => 'private',
            'post_parent'    => (int) $form_id,
            'author'         => (int) $user_id,
            'posts_per_page' => 1,
            'no_found_rows'  => true,
        ];

        if ( ! $user_id ) {
            if ( '' === (string) $token ) {
                return null;
            }

            // A guest entry is found by its token hash only (author 0 alone matches every guest).
            $args['author__in'] = [ 0 ];
            unset( $args['author'] );
            $args['meta_key']   = '_wpuf_progress_token'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one row, indexed key.
            $args['meta_value'] = (string) $token; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one row.
        }

        $posts = get_posts( $args );

        return $posts ? PartialEntry::from_post( $posts[0] ) : null;
    }

    /**
     * Save (create or update) the visitor's entry.
     *
     * @since WPUF_SINCE
     *
     * @param int    $form_id Form id
     * @param int    $user_id User id (0 for a guest)
     * @param string $token   Guest token hash ('' for a user)
     * @param array  $values  Values by field name (already sanitized)
     * @param int    $step    Step index
     * @param int    $expires Unix time it expires
     *
     * @return int Entry id (0 on failure)
     */
    public function save( $form_id, $user_id, $token, array $values, $step, $expires ) {
        $entry = $this->find( $form_id, $user_id, $token );
        $data  = [
            'post_type'   => self::TYPE,
            'post_status' => 'private',
            'post_parent' => (int) $form_id,
            'post_author' => (int) $user_id,
            'post_title'  => 'wpuf-partial-' . (int) $form_id,
        ];

        if ( $entry ) {
            $data['ID'] = $entry->get_id();
            $id         = wp_update_post( $data, true );
        } else {
            $id = wp_insert_post( $data, true );
        }

        if ( is_wp_error( $id ) || ! $id ) {
            return 0;
        }

        update_post_meta( $id, '_wpuf_progress_values', $values );
        update_post_meta( $id, '_wpuf_progress_step', (int) $step );
        update_post_meta( $id, '_wpuf_progress_expires', (int) $expires );

        if ( ! $user_id ) {
            update_post_meta( $id, '_wpuf_progress_token', (string) $token );
        }

        return (int) $id;
    }

    /**
     * One entry by id.
     *
     * @since WPUF_SINCE
     *
     * @param int $id Entry id
     *
     * @return PartialEntry|null
     */
    public function get( $id ) {
        $post = get_post( (int) $id );

        return $post && self::TYPE === $post->post_type ? PartialEntry::from_post( $post ) : null;
    }

    /**
     * Delete an entry.
     *
     * @since WPUF_SINCE
     *
     * @param int $id Entry id
     *
     * @return bool
     */
    public function delete( $id ) {
        $entry = $this->get( $id );

        return $entry ? (bool) wp_delete_post( $entry->get_id(), true ) : false;
    }

    /**
     * A page of a form's entries, newest first.
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id  Form id
     * @param int $page     Page, from 1
     * @param int $per_page Per page
     *
     * @return array `items` (PartialEntry[]) and `total`
     */
    public function for_form( $form_id, $page = 1, $per_page = 20 ) {
        $query = new \WP_Query(
            [
                'post_type'      => self::TYPE,
                'post_status'    => 'private',
                'post_parent'    => (int) $form_id,
                'posts_per_page' => max( 1, min( 100, (int) $per_page ) ),
                'paged'          => max( 1, (int) $page ),
                'orderby'        => 'modified',
                'order'          => 'DESC',
            ]
        );

        return [
            'items' => array_map( [ PartialEntry::class, 'from_post' ], $query->posts ),
            'total' => (int) $query->found_posts,
        ];
    }

    /**
     * How many entries a form has.
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return int
     */
    public function count_for_form( $form_id ) {
        return $this->for_form( $form_id, 1, 1 )['total'];
    }

    /**
     * Delete entries that expired (a batch).
     *
     * @since WPUF_SINCE
     *
     * @param int $now   Unix time
     * @param int $limit Most to delete in one run
     *
     * @return int How many were deleted
     */
    public function delete_expired( $now, $limit = 200 ) {
        $ids = get_posts(
            [
                'post_type'      => self::TYPE,
                'post_status'    => 'private',
                'posts_per_page' => (int) $limit,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- daily cron only.
                    [
                        'key'     => '_wpuf_progress_expires',
                        'value'   => (int) $now,
                        'compare' => '<',
                        'type'    => 'NUMERIC',
                    ],
                ],
            ]
        );

        foreach ( $ids as $id ) {
            wp_delete_post( (int) $id, true );
        }

        return count( $ids );
    }

    /**
     * Delete every entry of a form (the form was deleted).
     *
     * @since WPUF_SINCE
     *
     * @param int $form_id Form id
     *
     * @return void
     */
    public function delete_for_form( $form_id ) {
        $ids = get_posts(
            [
                'post_type'      => self::TYPE,
                'post_status'    => 'private',
                'post_parent'    => (int) $form_id,
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ]
        );

        foreach ( $ids as $id ) {
            wp_delete_post( (int) $id, true );
        }
    }
}
