<?php
/**
 * Post store
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Stores;

/**
 * Site posts the plugin reads or changes outside its own types: the pages
 * holding its shortcodes and blocks (setup wizard, setup checks, admin
 * Dashboard), page builder pages, and post types without a free store
 * (Tools).
 *
 * @since WPUF_SINCE
 */
class PostStore {

    /**
     * Pages that are published, drafts or private, every one.
     *
     * @since WPUF_SINCE
     *
     * @param string $orderby ID or title (ascending)
     *
     * @return \WP_Post[]
     */
    public function pages( $orderby ) {
        return get_posts(
            [
                'post_type'      => 'page',
                'post_status'    => [ 'publish', 'draft', 'private' ],
                'posts_per_page' => -1,
                'orderby'        => $orderby,
                'order'          => 'ASC',
            ]
        );
    }

    /**
     * Ids of the published and draft pages whose search matches a text.
     *
     * @since WPUF_SINCE
     *
     * @param string $needle Search text
     *
     * @return int[]
     */
    public function page_ids_matching( $needle ) {
        return get_posts(
            [
                'post_type'      => 'page',
                'post_status'    => [ 'publish', 'draft' ],
                'posts_per_page' => -1,
                'fields'         => 'ids',
                's'              => $needle,
            ]
        );
    }

    /**
     * Replace the content of a page.
     *
     * @since WPUF_SINCE
     *
     * @param int    $page_id Page id
     * @param string $content Content
     *
     * @return int|\WP_Error As wp_update_post()
     */
    public function set_content( $page_id, $content ) {
        return wp_update_post(
            [
                'ID'           => $page_id,
                'post_content' => $content,
            ]
        );
    }

    /**
     * Type and content of the published pages and posts that hold a WPUF
     * shortcode or the post form block (one content read).
     *
     * @since WPUF_SINCE
     *
     * @return object[] post_type, post_content
     */
    public function published_with_wpuf_content() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT post_type, post_content FROM {$wpdb->posts} WHERE post_type IN ( 'page', 'post' ) AND post_status = 'publish' AND ( post_content LIKE %s OR post_content LIKE %s )",
                '%' . $wpdb->esc_like( '[wpuf' ) . '%',
                '%' . $wpdb->esc_like( 'wp:wpuf/post-form' ) . '%'
            )
        );
    }

    /**
     * Id and content of the pages (not trashed, auto drafts or revisions)
     * that hold a WPUF shortcode.
     *
     * @since WPUF_SINCE
     *
     * @return object[] ID, post_content
     */
    public function pages_with_wpuf_shortcode() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of page content for the settings screen.
        return (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND post_content LIKE %s",
                '%' . $wpdb->esc_like( '[wpuf' ) . '%'
            )
        );
    }

    /**
     * Ids of the posts whose Profile block (Pro's User Directory) holds the record of the user
     * who edited them, as versions before 5.0.0 saved it. Not revisions.
     *
     * @since WPUF_SINCE
     *
     * @return int[]
     */
    public function ids_with_saved_editor() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- kept by SavedEditorSearch.
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_content LIKE %s",
                '%' . $wpdb->esc_like( '<!-- wp:wpuf-ud/profile {' ) . '%' . $wpdb->esc_like( '"userObject":' ) . '%'
            )
        );

        return array_map( 'intval', (array) $ids );
    }

    /**
     * Ids of the posts with a meta key, of any value ('') or of one value.
     *
     * @since WPUF_SINCE
     *
     * @param string $key   Meta key
     * @param string $value Meta value, '' for any
     *
     * @return int[]
     */
    public function ids_with_meta( $key, $value = '' ) {
        global $wpdb;

        $sql = '' === $value
            ? $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $key )
            : $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", $key, $value );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
        return array_map( 'intval', (array) $wpdb->get_col( $sql ) );
    }

    /**
     * Force-delete every post of a type (published, draft, pending, trashed).
     *
     * @since WPUF_SINCE
     *
     * @param string $post_type Post type
     *
     * @return int Posts deleted
     */
    public function delete_all_of_type( $post_type ) {
        $ids = get_posts(
            [
                'post_type'      => $post_type,
                'posts_per_page' => -1,
                'post_status'    => [ 'publish', 'draft', 'pending', 'trash' ],
                'fields'         => 'ids',
            ]
        );

        foreach ( $ids as $id ) {
            wp_delete_post( $id, true );
        }

        return count( $ids );
    }
}
