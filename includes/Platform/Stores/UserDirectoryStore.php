<?php
/**
 * User directory store
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Stores;

use WeDevs\Wpuf\Platform\Contracts\DataStore;
use WeDevs\Wpuf\Platform\Models\UserDirectory;
use WP_Error;

/**
 * The only reader and writer of user directories (`wpuf_user_listing`
 * posts, settings as JSON in `post_content`, the shape the free and Pro
 * shortcodes read).
 *
 * @since WPUF_SINCE
 */
class UserDirectoryStore implements DataStore {

    use QueriesPosts;

    /**
     * Directory post type
     */
    const POST_TYPE = 'wpuf_user_listing';

    /**
     * Statuses a directory can have in the list.
     */
    const STATUSES = [ 'publish', 'draft', 'trash' ];

    /**
     * Whether the id is a directory.
     *
     * @since WPUF_SINCE
     *
     * @param int $id Post id
     *
     * @return bool
     */
    public function exists( $id ) {
        return self::POST_TYPE === get_post_type( absint( $id ) );
    }

    /**
     * The directory post.
     *
     * @since WPUF_SINCE
     *
     * @param int $id Post id
     *
     * @return \WP_Post|null
     */
    public function read( $id ) {
        return $this->exists( $id ) ? get_post( absint( $id ) ) : null;
    }

    /**
     * The directory model.
     *
     * @since WPUF_SINCE
     *
     * @param int $id Post id
     *
     * @return UserDirectory|null
     */
    public function find( $id ) {
        $post = $this->read( $id );

        return $post ? UserDirectory::from_post( $post ) : null;
    }

    /**
     * Directory ids, newest first.
     *
     * @since WPUF_SINCE
     *
     * @param array $args `status` (publish|draft|trash, default not trashed), `search` (title), `page`, `per_page`
     *
     * @return int[]
     */
    public function query( array $args = [] ) {
        return $this->query_ids( self::POST_TYPE, $this->list_args( $args ) );
    }

    /**
     * Number of directories matching the args (paging ignored).
     *
     * @since WPUF_SINCE
     *
     * @param array $args Same as query()
     *
     * @return int
     */
    public function count( array $args = [] ) {
        return $this->count_posts( self::POST_TYPE, $this->list_args( $args ) );
    }

    /**
     * Models of a page of directories, posts primed in one query.
     *
     * @since WPUF_SINCE
     *
     * @param array $args Same as query()
     *
     * @return UserDirectory[]
     */
    public function page( array $args = [] ) {
        $ids = $this->query( $args );

        _prime_post_caches( $ids, false, false );

        return array_values( array_filter( array_map( [ $this, 'find' ], $ids ) ) );
    }

    /**
     * Directories per status, plus `all` (not trashed) and `total` (every status).
     *
     * @since WPUF_SINCE
     *
     * @return int[]
     */
    public function status_counts() {
        global $wpdb;

        // One grouped query: wp_count_posts() returns nothing for a post type
        // that is not registered (Pro's module keeps directories unregistered).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- small aggregate, changes with every list action.
        $rows   = $wpdb->get_results( $wpdb->prepare( "SELECT post_status, COUNT(*) AS num FROM {$wpdb->posts} WHERE post_type = %s GROUP BY post_status", self::POST_TYPE ), ARRAY_A );
        $counts = wp_list_pluck( (array) $rows, 'num', 'post_status' );
        $out    = [];

        foreach ( self::STATUSES as $status ) {
            $out[ $status ] = isset( $counts[ $status ] ) ? (int) $counts[ $status ] : 0;
        }

        $out['all']   = $out['publish'] + $out['draft'];
        $out['total'] = array_sum( array_map( 'intval', $counts ) );

        return $out;
    }

    /**
     * Create a directory.
     *
     * @since WPUF_SINCE
     *
     * @param string $title    Title
     * @param array  $settings Settings
     *
     * @return int|WP_Error New id
     */
    public function create( $title, array $settings ) {
        return wp_insert_post(
            [
                'post_title'   => $title,
                'post_type'    => self::POST_TYPE,
                'post_status'  => 'publish',
                'post_content' => $this->encode( $settings ),
            ],
            true
        );
    }

    /**
     * Update a directory's title and settings.
     *
     * @since WPUF_SINCE
     *
     * @param int    $id       Directory id
     * @param string $title    Title
     * @param array  $settings Settings (the whole stored array)
     *
     * @return int|WP_Error
     */
    public function update( $id, $title, array $settings ) {
        return wp_update_post(
            [
                'ID'           => absint( $id ),
                'post_title'   => $title,
                'post_content' => $this->encode( $settings ),
            ],
            true
        );
    }

    /**
     * Copy a directory (Pro's duplicate: title "Name (#id)", published).
     *
     * @since WPUF_SINCE
     *
     * @param int $id Directory id
     *
     * @return int|WP_Error New id
     */
    public function duplicate( $id ) {
        $post = $this->read( $id );

        if ( ! $post ) {
            return new WP_Error( 'wpuf_user_directory_not_found', __( 'Directory not found.', 'wp-user-frontend' ) );
        }

        return wp_insert_post(
            [
                'post_title'   => $post->post_title . ' (#' . $post->ID . ')',
                'post_type'    => self::POST_TYPE,
                'post_status'  => 'publish',
                'post_content' => wp_slash( $post->post_content ),
            ],
            true
        );
    }

    /**
     * Move to the trash.
     *
     * @since WPUF_SINCE
     *
     * @param int $id Directory id
     *
     * @return bool
     */
    public function trash( $id ) {
        return (bool) wp_trash_post( absint( $id ) );
    }

    /**
     * Restore from the trash as published (Pro's restore).
     *
     * @since WPUF_SINCE
     *
     * @param int $id Directory id
     *
     * @return bool
     */
    public function restore( $id ) {
        if ( ! wp_untrash_post( absint( $id ) ) ) {
            return false;
        }

        return ! is_wp_error(
            wp_update_post(
                [
                    'ID' => absint( $id ),
                    'post_status' => 'publish',
                ], true
            )
        );
    }

    /**
     * Delete for good.
     *
     * @since WPUF_SINCE
     *
     * @param int $id Directory id
     *
     * @return bool
     */
    public function delete( $id ) {
        return (bool) wp_delete_post( absint( $id ), true );
    }

    /**
     * List args: one status (trash only when asked), title search, newest first.
     *
     * @param array $args Request args
     *
     * @return array
     */
    private function list_args( array $args ) {
        $status = isset( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ? $args['status'] : [ 'publish', 'draft' ];

        return [
            'status'         => $status,
            'search'         => isset( $args['search'] ) ? (string) $args['search'] : '',
            // Titles only: post_content is the settings JSON.
            'search_columns' => [ 'post_title' ],
            'per_page'       => isset( $args['per_page'] ) ? (int) $args['per_page'] : -1,
            'page'           => isset( $args['page'] ) ? (int) $args['page'] : 1,
            'orderby'        => 'ID',
            // Oldest first for the shortcode with no id (develop's first directory).
            'order'          => isset( $args['order'] ) && 'ASC' === $args['order'] ? 'ASC' : 'DESC',
        ];
    }

    /**
     * The posts and pages that show each directory, from one read of the
     * posts carrying the shortcodes: `[wpuf_user_listing id="N"]`,
     * `[wpuf_user_listing_id N]` (or `="N"`), and the id-less
     * `[wpuf_user_listing]` for the directory it shows ($first_id, free).
     *
     * @since WPUF_SINCE
     *
     * @param int[] $ids      Directory ids
     * @param int   $first_id Directory the id-less shortcode shows (0: none)
     *
     * @return array Directory id => post ids
     */
    public function embedding_posts( array $ids, $first_id = 0 ) {
        global $wpdb;

        $ids   = array_values( array_filter( array_map( 'absint', $ids ) ) );
        $found = array_fill_keys( $ids, [] );

        if ( ! $ids ) {
            return $found;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read for the directories list.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_content FROM {$wpdb->posts}
                WHERE post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
                AND post_type NOT IN ( 'revision', 'attachment', %s )
                AND post_content LIKE %s",
                self::POST_TYPE,
                '%' . $wpdb->esc_like( '[wpuf_user_listing' ) . '%'
            )
        );

        foreach ( (array) $rows as $row ) {
            if ( ! preg_match_all( '/\[wpuf_user_listing(_id)?\b([^\]]*)\]/', (string) $row->post_content, $matches, PREG_SET_ORDER ) ) {
                continue;
            }

            foreach ( $matches as $match ) {
                if ( $match[1] ) {
                    $id = preg_match( '/(\d+)/', $match[2], $number ) ? (int) $number[1] : 0;
                } elseif ( preg_match( '/\bid\s*=\s*["\']?(\d+)/', $match[2], $number ) ) {
                    $id = (int) $number[1];
                } else {
                    $id = (int) $first_id;
                }

                if ( isset( $found[ $id ] ) && ! in_array( (int) $row->ID, $found[ $id ], true ) ) {
                    $found[ $id ][] = (int) $row->ID;
                }
            }
        }

        return $found;
    }

    /**
     * Settings as stored: JSON, slashed for wp_insert_post(), `<` `>` `&`
     * escaped so a content filter (kses for users without unfiltered_html)
     * finds no markup in it.
     *
     * @param array $settings Settings
     *
     * @return string
     */
    private function encode( array $settings ) {
        return wp_slash( wp_json_encode( $settings, JSON_HEX_TAG | JSON_HEX_AMP ) );
    }

    /**
     * Whether any directory exists (any status but trash).
     *
     * @since WPUF_SINCE
     *
     * @return bool
     */
    public function any_exists() {
        $ids = get_posts(
            [
                'post_type'      => 'wpuf_user_listing',
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'fields'         => 'ids',
            ]
        );

        return ! empty( $ids );
    }
}
