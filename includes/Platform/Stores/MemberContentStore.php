<?php
/**
 * Member content store
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Stores;

/**
 * What a directory member made public, for the profile tabs: published
 * posts, approved comments on published posts and uploaded files (not
 * the ones sent in private messages, not the ones of drafts or private
 * posts). The only reader of these rows for the User Directory.
 *
 * @since WPUF_SINCE
 */
class MemberContentStore {

    /**
     * How many files the Files tab lists at most (develop's cap).
     *
     * @since WPUF_SINCE
     */
    const FILES_CAP = 200;

    /**
     * A page of the member's published posts.
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id   Member
     * @param int    $page      Page (from 1)
     * @param int    $per_page  Per page
     * @param string $post_type Post type
     *
     * @return array { posts: \WP_Post[], total: int }
     */
    public function posts( $user_id, $page, $per_page, $post_type = 'post' ) {
        $query = new \WP_Query(
            [
                'author'                 => (int) $user_id,
                'post_type'              => $post_type,
                'post_status'            => 'publish',
                'posts_per_page'         => (int) $per_page,
                'paged'                  => max( 1, (int) $page ),
                'ignore_sticky_posts'    => true,
                'update_post_term_cache' => false,
            ]
        );

        // The featured images of the page in one query.
        update_post_thumbnail_cache( $query );

        return [
            'posts' => $query->posts,
            'total' => (int) $query->found_posts,
        ];
    }

    /**
     * A page of the member's approved comments on published posts, with
     * their posts loaded in one query.
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id  Member
     * @param int $page     Page (from 1)
     * @param int $per_page Per page
     *
     * @return array { comments: \WP_Comment[], total: int }
     */
    public function comments( $user_id, $page, $per_page ) {
        $args = [
            'user_id'     => (int) $user_id,
            'status'      => 'approve',
            'post_status' => 'publish',
            'type'        => 'comment',
        ];

        $total    = (int) get_comments( $args + [ 'count' => true ] );
        $comments = $total ? get_comments(
            $args + [
                'orderby' => 'comment_date_gmt',
                'order'   => 'DESC',
                'number'  => (int) $per_page,
                'offset'  => ( max( 1, (int) $page ) - 1 ) * (int) $per_page,
            ]
        ) : [];

        if ( $comments ) {
            _prime_post_caches( array_unique( wp_list_pluck( $comments, 'comment_post_ID' ) ), false, false );

            // A password-protected post's comments stay hidden (WordPress core hides them too).
            $comments = array_values(
                array_filter(
                    $comments,
                    function ( $comment ) {
                        return ! post_password_required( (int) $comment->comment_post_ID );
                    }
                )
            );
        }

        return [
            'comments' => $comments,
            'total'    => $total,
        ];
    }

    /**
     * The member's uploads the viewer may see: attached to a published post,
     * or unattached and held by one of the member's profile form file fields.
     * Other unattached uploads, files sent in private messages and files of
     * fields the member keeps private ("Only me") are left out.
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id Member
     *
     * @return \WP_Post[]
     */
    public function files( $user_id ) {
        $files = get_posts(
            [
                'post_type'              => 'attachment',
                'author'                 => (int) $user_id,
                'post_status'            => 'inherit',
                'posts_per_page'         => self::FILES_CAP,
                'exclude'                => array_merge( $this->message_files( $user_id ), $this->hidden_files( $user_id ) ),
                'update_post_term_cache' => false,
            ]
        );

        $parents = array_unique( array_filter( wp_list_pluck( $files, 'post_parent' ) ) );

        if ( $parents ) {
            _prime_post_caches( $parents, false, false );
        }

        $field_files = $this->profile_field_files( $user_id );

        return array_values(
            array_filter(
                $files,
                function ( $file ) use ( $field_files ) {
                    if ( ! $file->post_parent ) {
                        return in_array( (int) $file->ID, $field_files, true );
                    }

                    return 'publish' === get_post_status( $file->post_parent );
                }
            )
        );
    }

    /**
     * Attachment ids held by the member's profile form file and image
     * fields (the "Only me" ones are dropped by hidden_files()).
     *
     * @param int $user_id Member
     *
     * @return int[]
     */
    private function profile_field_files( $user_id ) {
        $names = [];
        $forms = get_posts(
            [
                'post_type'   => 'wpuf_profile',
                'post_status' => 'publish',
                'numberposts' => -1,
                'fields'      => 'ids',
            ]
        );

        foreach ( $forms as $form_id ) {
            foreach ( (array) wpuf_get_form_fields( $form_id ) as $field ) {
                if ( ! empty( $field['name'] ) && in_array( $field['input_type'] ?? '', [ 'file_upload', 'image_upload' ], true ) ) {
                    $names[ sanitize_key( $field['name'] ) ] = true;
                }
            }
        }

        $ids = [];

        foreach ( array_keys( $names ) as $name ) {
            foreach ( (array) get_user_meta( (int) $user_id, $name, false ) as $value ) {
                $ids = array_merge( $ids, wp_parse_id_list( is_scalar( $value ) || is_array( $value ) ? $value : [] ) );
            }
        }

        return array_values( array_unique( array_filter( $ids ) ) );
    }

    /**
     * Attachment ids the viewer may not see: held by profile fields the
     * member set to "Only me" (Pro's field privacy fills this in).
     *
     * @param int $user_id Member
     *
     * @return int[]
     */
    private function hidden_files( $user_id ) {
        /**
         * Filters the attachment ids of a member that the current viewer may not see.
         *
         * @since WPUF_SINCE
         *
         * @param int[] $ids     Attachment ids
         * @param int   $user_id Member
         */
        return array_map( 'intval', (array) apply_filters( 'wpuf_ud_member_hidden_file_ids', [], (int) $user_id ) );
    }

    /**
     * Attachment ids the member sent or got in private messages (Pro's
     * messages table, when it exists).
     *
     * @param int $user_id Member
     *
     * @return int[]
     */
    private function message_files( $user_id ) {
        global $wpdb;

        $table = $wpdb->prefix . 'wpuf_message';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Pro's messages table has no API; one read per profile tab, only the user's own rows that carry files.
        if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
            return [];
        }

        $rows = $wpdb->get_col( $wpdb->prepare( "SELECT message FROM {$table} WHERE ( `from` = %d OR `to` = %d ) AND message LIKE %s", $user_id, $user_id, '%' . $wpdb->esc_like( 'files' ) . '%' ) );
        // phpcs:enable

        $ids = [];

        foreach ( $rows as $row ) {
            $data = wpuf_safe_unserialize( $row );

            if ( is_array( $data ) && ! empty( $data['files'] ) && is_array( $data['files'] ) ) {
                $ids = array_merge( $ids, array_map( 'intval', $data['files'] ) );
            }
        }

        return array_values( array_unique( array_filter( $ids ) ) );
    }
}
