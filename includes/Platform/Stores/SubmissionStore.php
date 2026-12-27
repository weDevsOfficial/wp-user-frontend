<?php
/**
 * Submission store
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Stores;

use WeDevs\Wpuf\Platform\Contracts\DataStore;
use WP_Query;

/**
 * The plugin's own meta on posts submitted through its forms: the form
 * (`_wpuf_form_id`), the order and payment state of a paid post
 * (`_wpuf_order_id`, `_wpuf_payment_status`) and the quota flag
 * (`wpuf_post_status`: new_draft / published).
 *
 * @since WPUF_SINCE
 */
class SubmissionStore implements DataStore {

    /**
     * Meta keys.
     */
    const FORM           = '_wpuf_form_id';
    const ORDER          = '_wpuf_order_id';
    const PAYMENT_STATUS = '_wpuf_payment_status';
    const QUOTA_FLAG     = 'wpuf_post_status';

    /**
     * Meta key: the admin "lock frontend editing" flag of a post.
     *
     * @since WPUF_SINCE
     */
    const LOCK = '_wpuf_lock_editing_post';

    /**
     * Meta key: when the lock was set (frontend edit screen).
     *
     * @since WPUF_SINCE
     */
    const LOCK_TIME = '_wpuf_lock_user_editing_post_time';

    /**
     * Meta key: a draft saved before the first real submission (cleared
     * when it is submitted, so the submission counts as new).
     *
     * @since WPUF_SINCE
     */
    const DRAFT_PENDING = '_wpuf_draft_pending';

    /**
     * Whether a post was submitted through a form.
     *
     * @since WPUF_SINCE
     *
     * @param int $id Post id
     *
     * @return bool
     */
    public function exists( $id ) {
        return '' !== get_post_meta( $id, self::FORM, true );
    }

    /**
     * The submission facts of a post.
     *
     * @since WPUF_SINCE
     *
     * @param int $id Post id
     *
     * @return array|null { post, form_id, order_id, payment_status, quota_flag }, null for a missing post
     */
    public function read( $id ) {
        $post = get_post( $id );

        if ( ! $post ) {
            return null;
        }

        return [
            'post'           => $post,
            'form_id'        => (int) get_post_meta( $post->ID, self::FORM, true ),
            'order_id'       => $this->order_id( $post->ID ),
            'payment_status' => $this->payment_status( $post->ID ),
            'quota_flag'     => $this->quota_flag( $post->ID ),
        ];
    }

    /**
     * The submission facts of a post (DataStore).
     *
     * @since WPUF_SINCE
     *
     * @param int $id Post id
     *
     * @return array|null
     */
    public function find( $id ) {
        return $this->read( $id );
    }

    /**
     * Submissions by order id (`order_id`) or form (`form_id`), as posts.
     *
     * @since WPUF_SINCE
     *
     * @param array $args { @type string $order_id @type int $form_id @type string|array $status Post status (default any) }
     *
     * @return \WP_Post[]
     */
    public function query( array $args = [] ) {
        $query = [
            'post_type'      => 'any',
            'post_status'    => isset( $args['status'] ) ? $args['status'] : 'any',
            'posts_per_page' => isset( $args['per_page'] ) ? (int) $args['per_page'] : -1,
            'no_found_rows'  => true,
            'meta_query'     => [], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the plugin's own meta.
        ];

        if ( ! empty( $args['order_id'] ) ) {
            $query['meta_query'][] = [
				'key' => self::ORDER,
				'value' => (string) $args['order_id'],
			];
        }

        if ( ! empty( $args['form_id'] ) ) {
            $query['meta_query'][] = [
				'key' => self::FORM,
				'value' => (int) $args['form_id'],
			];
        }

        return get_posts( $query );
    }

    /**
     * Submissions matching the args.
     *
     * @since WPUF_SINCE
     *
     * @param array $args As query()
     *
     * @return int
     */
    public function count( array $args = [] ) {
        return count( $this->query( $args ) );
    }

    /**
     * The unpublished post of an order (id and status), as the payment
     * handlers look it up.
     *
     * @since WPUF_SINCE
     *
     * @param string $order_id Order id
     *
     * @return object|null `{ ID, post_status }`
     */
    public function find_by_order( $order_id ) {
        global $wpdb;

        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT p.ID, p.post_status FROM {$wpdb->posts} p, {$wpdb->postmeta} m WHERE p.ID = m.post_id AND p.post_status <> 'publish' AND m.meta_key = %s AND m.meta_value = %s",
                self::ORDER,
                $order_id
            )
        );

        return is_object( $row ) ? $row : null;
    }

    /**
     * The form id of a submission.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return int
     */
    public function form_id( $post_id ) {
        return (int) get_post_meta( $post_id, self::FORM, true );
    }

    /**
     * The order id of a paid submission ('' when none).
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return string
     */
    public function order_id( $post_id ) {
        return (string) get_post_meta( $post_id, self::ORDER, true );
    }

    /**
     * Give a submission its order id, once: a stored order id is kept (the
     * handlers call this with a fresh id on every pass).
     *
     * @since WPUF_SINCE
     *
     * @param int    $post_id  Post id
     * @param string $order_id Order id
     *
     * @return void
     */
    public function set_order_once( $post_id, $order_id ) {
        if ( '' === $this->order_id( $post_id ) ) {
            update_post_meta( $post_id, self::ORDER, $order_id );
        }
    }

    /**
     * The payment status of a submission ('' when none).
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return string
     */
    public function payment_status( $post_id ) {
        return (string) get_post_meta( $post_id, self::PAYMENT_STATUS, true );
    }

    /**
     * Store the payment status of a submission (pending, completed, ...).
     *
     * @since WPUF_SINCE
     *
     * @param int    $post_id Post id
     * @param string $status  Status
     *
     * @return void
     */
    public function set_payment_status( $post_id, $status ) {
        update_post_meta( $post_id, self::PAYMENT_STATUS, $status );
    }

    /**
     * Drop the payment status of a submission that has nothing to pay.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return void
     */
    public function clear_payment_status( $post_id ) {
        delete_post_meta( $post_id, self::PAYMENT_STATUS );
    }

    /**
     * The quota flag of a submission ('', new_draft or published).
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return string
     */
    public function quota_flag( $post_id ) {
        return (string) get_post_meta( $post_id, self::QUOTA_FLAG, true );
    }

    /**
     * Store the quota flag of a submission.
     *
     * @since WPUF_SINCE
     *
     * @param int    $post_id Post id
     * @param string $flag    new_draft or published
     *
     * @return void
     */
    public function set_quota_flag( $post_id, $flag ) {
        update_post_meta( $post_id, self::QUOTA_FLAG, $flag );
    }

    /**
     * Change the status of a submitted post.
     *
     * @since WPUF_SINCE
     *
     * @param int    $post_id Post id
     * @param string $status  Post status
     *
     * @return int|\WP_Error
     */
    public function set_post_status( $post_id, $status ) {
        return wp_update_post(
            [
				'ID' => $post_id,
				'post_status' => $status,
			], true
        );
    }

    /**
     * Set the form a post was submitted with (the admin "form selection" metabox).
     *
     * @since WPUF_SINCE
     *
     * @param int        $post_id Post id
     * @param int|string $form_id Form id, or '' to clear the selection
     *
     * @return void
     */
    public function set_form_id( $post_id, $form_id ) {
        update_post_meta( $post_id, self::FORM, $form_id );
    }

    /**
     * The "lock frontend editing" flag of a post ('yes' / 'no' / '').
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return string
     */
    public function lock( $post_id ) {
        return (string) get_post_meta( $post_id, self::LOCK, true );
    }

    /**
     * When the lock was set, as stored (empty when never locked from the frontend).
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return string
     */
    public function lock_time( $post_id ) {
        return (string) get_post_meta( $post_id, self::LOCK_TIME, true );
    }

    /**
     * Set the "lock frontend editing" flag of a post.
     *
     * @since WPUF_SINCE
     *
     * @param int    $post_id Post id
     * @param string $value   'yes', 'no' or ''
     *
     * @return void
     */
    public function set_lock( $post_id, $value ) {
        update_post_meta( $post_id, self::LOCK, $value );
    }

    /**
     * Detach posts from their author (privacy eraser): post_author becomes 0.
     *
     * @since WPUF_SINCE
     *
     * @param int[] $post_ids Post ids
     *
     * @return int Rows changed
     */
    public function detach_author( array $post_ids ) {
        global $wpdb;

        $post_ids = array_values( array_filter( array_map( 'absint', $post_ids ) ) );

        if ( empty( $post_ids ) ) {
            return 0;
        }

        $placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only
        return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_author = 0 WHERE ID IN ({$placeholders})", $post_ids ) );
    }

    /**
     * Whether a user is the author of a post this form made.
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id User id
     * @param int $form_id Form id
     *
     * @return bool
     */
    public function user_has_entry( $user_id, $form_id ) {
        return (bool) get_posts(
            [
                'post_type'      => array_values( get_post_types() ), // 'any' skips the types hidden from search.
                'post_status'    => array_values( get_post_stati() ),
                'author'         => (int) $user_id,
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_query'     => $this->by_form( $form_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the plugin's own meta.
            ]
        );
    }

    /**
     * Set when the lock was set ('' clears it).
     *
     * @since WPUF_SINCE
     *
     * @param int        $post_id Post id
     * @param int|string $value   Timestamp or ''
     *
     * @return void
     */
    public function set_lock_time( $post_id, $value ) {
        update_post_meta( $post_id, self::LOCK_TIME, $value );
    }

    /**
     * How many posts of a type a user has in each status the account's
     * posts table lists (publish, pending, draft, future, private; 0 when
     * none).
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id   User id
     * @param string $post_type Post type
     *
     * @return int[] status => count
     */
    public function status_counts( $user_id, $post_type ) {
        global $wpdb;

        $counts = array_fill_keys( [ 'publish', 'pending', 'draft', 'future', 'private' ], 0 );
        $rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->prepare(
                "SELECT post_status, COUNT(*) AS total FROM {$wpdb->posts} WHERE post_author = %d AND post_type = %s GROUP BY post_status",
                $user_id,
                $post_type
            )
        );

        foreach ( (array) $rows as $row ) {
            if ( isset( $counts[ $row->post_status ] ) ) {
                $counts[ $row->post_status ] = (int) $row->total;
            }
        }

        return $counts;
    }

    /**
     * Mark a post as a draft saved before its first submission.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return void
     */
    public function set_draft_pending( $post_id ) {
        update_post_meta( $post_id, self::DRAFT_PENDING, 1 );
    }

    /**
     * The `_wpuf_form_id` meta query of one form.
     *
     * @param int $form_id Form id
     *
     * @return array
     */
    private function by_form( $form_id ) {
        return [
            [
                'key'   => self::FORM,
                'value' => (int) $form_id,
            ],
        ];
    }

    /**
     * A page of one form's submissions with the total, in one query.
     *
     * @since WPUF_SINCE
     *
     * @param int    $form_id   Form id
     * @param string $post_type The post type the form creates
     * @param array  $args {
     *     @type string|string[] $status   Post status (any)
     *     @type int             $per_page Per page
     *     @type int             $page     Page
     *     @type string          $orderby  WP_Query orderby (allowlisted by the caller)
     *     @type string          $order    ASC|DESC
     *     @type string          $search   Search term
     * }
     *
     * @return array{posts: \WP_Post[], total: int}
     */
    public function form_page( $form_id, $post_type, array $args ) {
        $query_args = [
            'post_type'      => $post_type,
            'post_status'    => isset( $args['status'] ) ? $args['status'] : 'any',
            'posts_per_page' => isset( $args['per_page'] ) ? (int) $args['per_page'] : 10,
            'paged'          => isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1,
            'meta_query'     => $this->by_form( $form_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the plugin's own meta.
        ];

        foreach ( [ 'orderby', 'order' ] as $key ) {
            if ( ! empty( $args[ $key ] ) ) {
                $query_args[ $key ] = $args[ $key ];
            }
        }

        if ( isset( $args['search'] ) && '' !== $args['search'] ) {
            $query_args['s'] = $args['search'];
        }

        $query = new WP_Query( $query_args );

        return [
            'posts' => $query->posts,
            'total' => (int) $query->found_posts,
        ];
    }

    /**
     * One form's submissions per post status. Without a search one grouped
     * query; a search needs WP_Query's search SQL, so it counts status by status.
     *
     * @since WPUF_SINCE
     *
     * @param int      $form_id   Form id
     * @param string   $post_type The post type the form creates
     * @param string[] $statuses  Statuses to count
     * @param string   $search    Search term
     *
     * @return array<string, int> Status => count (every status given)
     */
    public function form_status_counts( $form_id, $post_type, array $statuses, $search = '' ) {
        global $wpdb;

        $counts = array_fill_keys( $statuses, 0 );

        if ( ! $statuses ) {
            return $counts;
        }

        if ( '' !== (string) $search ) {
            foreach ( $statuses as $status ) {
                $query = new WP_Query(
                    [
                        'post_type'      => $post_type,
                        'post_status'    => $status,
                        'posts_per_page' => 1,
                        'fields'         => 'ids',
                        's'              => $search,
                        'meta_query'     => $this->by_form( $form_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the plugin's own meta.
                    ]
                );

                $counts[ $status ] = (int) $query->found_posts;
            }

            return $counts;
        }

        $in = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one count for the statuses; the IN () placeholders are built above.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.post_status, COUNT(*) AS total FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s
                WHERE p.post_type = %s AND p.post_status IN ( {$in} )
                GROUP BY p.post_status",
                array_merge( [ self::FORM, (string) absint( $form_id ), (string) $post_type ], $statuses )
            )
        );
        // phpcs:enable

        foreach ( (array) $rows as $row ) {
            if ( isset( $counts[ $row->post_status ] ) ) {
                $counts[ $row->post_status ] = (int) $row->total;
            }
        }

        return $counts;
    }

    /**
     * Submissions of several forms in one grouped query: per form, the posts of
     * the form's post type it created (any status but trash and auto-draft, as
     * WP_Query's `any`) and the pending ones.
     *
     * @since WPUF_SINCE
     *
     * @param array<int, string> $types Form id => the post type it creates
     *
     * @return array<int, array{all: int, pending: int}>
     */
    public function form_counts( array $types ) {
        global $wpdb;

        if ( ! $types ) {
            return [];
        }

        $ids      = array_map( 'strval', array_keys( $types ) );
        $excluded = array_values( get_post_stati( [ 'exclude_from_search' => true ] ) );
        $id_in    = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
        $ex_in    = $excluded ? implode( ',', array_fill( 0, count( $excluded ), '%s' ) ) : "''";

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one count for many forms; the IN () placeholders are built above.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT pm.meta_value AS form_id, p.post_type, p.post_status, COUNT(*) AS total
                FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key = %s AND pm.meta_value IN ( {$id_in} ) AND p.post_status NOT IN ( {$ex_in} )
                GROUP BY pm.meta_value, p.post_type, p.post_status",
                array_merge( [ self::FORM ], $ids, $excluded )
            )
        );
        // phpcs:enable

        $counts = array_fill_keys(
            array_keys( $types ),
            [
                'all'     => 0,
                'pending' => 0,
            ]
        );

        foreach ( (array) $rows as $row ) {
            $form_id = (int) $row->form_id;

            // A form counts only the posts of its own post type.
            if ( ! isset( $types[ $form_id ] ) || $types[ $form_id ] !== $row->post_type ) {
                continue;
            }

            $counts[ $form_id ]['all'] += (int) $row->total;

            if ( 'pending' === $row->post_status ) {
                $counts[ $form_id ]['pending'] += (int) $row->total;
            }
        }

        return $counts;
    }

    /**
     * One form's submissions per day (the post's local date) since a time.
     *
     * @since WPUF_SINCE
     *
     * @param int      $form_id   Form id
     * @param string   $post_type The post type the form creates
     * @param string[] $statuses  Statuses counted
     * @param string   $since     Y-m-d H:i:s
     *
     * @return array<string, int> Y-m-d => count
     */
    public function form_daily_counts( $form_id, $post_type, array $statuses, $since ) {
        global $wpdb;

        if ( ! $statuses ) {
            return [];
        }

        $in = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one grouped count; the IN () placeholders are built above.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DATE(p.post_date) AS day, COUNT(*) AS total FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s
                WHERE p.post_type = %s AND p.post_status IN ( {$in} ) AND p.post_date >= %s
                GROUP BY DATE(p.post_date)",
                array_merge( [ self::FORM, (string) absint( $form_id ), (string) $post_type ], $statuses, [ (string) $since ] )
            )
        );
        // phpcs:enable

        return array_map( 'intval', wp_list_pluck( (array) $rows, 'total', 'day' ) );
    }

    /**
     * The latest submissions of one form, newest first.
     *
     * @since WPUF_SINCE
     *
     * @param int      $form_id   Form id
     * @param string   $post_type The post type the form creates
     * @param string[] $statuses  Statuses
     * @param int      $limit     How many
     *
     * @return \WP_Post[]
     */
    public function form_latest( $form_id, $post_type, array $statuses, $limit = 5 ) {
        return get_posts(
            [
                'post_type'      => $post_type,
                'post_status'    => $statuses,
                'posts_per_page' => (int) $limit,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'meta_query'     => $this->by_form( $form_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the plugin's own meta.
            ]
        );
    }

    /**
     * Every row of one meta key of a submitted post (get_post_meta() not single).
     *
     * @since WPUF_SINCE
     *
     * @param int    $post_id Post id
     * @param string $key     Meta key
     *
     * @return array
     */
    public function meta_values( $post_id, $key ) {
        return get_post_meta( $post_id, $key, false );
    }

    /**
     * Posts submitted through a form (any status but trash, auto-draft and
     * inherit): since a date, in the period before it, and all of them (the
     * admin Dashboard submissions tile).
     *
     * @since WPUF_SINCE
     *
     * @param string $start  Start of this period (site time, Y-m-d H:i:s)
     * @param string $before Start of the period before (site time, Y-m-d H:i:s)
     *
     * @return object|null current, previous, total
     */
    public function period_counts( $start, $before ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT SUM( p.post_date >= %s ) AS current, SUM( p.post_date >= %s AND p.post_date < %s ) AS previous, COUNT(*) AS total
                FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wpuf_form_id'
                WHERE p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )",
                $start,
                $before,
                $start
            )
        );
    }

    /**
     * A page of a user's posts (WP_Query args as the dashboard query filter
     * leaves them).
     *
     * @since WPUF_SINCE
     *
     * @param array $args WP_Query args
     *
     * @return array { @type \WP_Post[] $posts @type int $total @type int $pages }
     */
    public function author_page( array $args ) {
        $query = new WP_Query( $args );

        // The rows show the featured image: load them all at once.
        update_post_thumbnail_cache( $query );

        return [
            'posts' => $query->posts,
            'total' => (int) $query->found_posts,
            'pages' => (int) $query->max_num_pages,
        ];
    }

    /**
     * How many posts of a type a user has since a date (any status but
     * trash / auto draft; '' or not a date: all time).
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id User id
     * @param string $type    Post type
     * @param string $since   Y-m-d H:i:s
     *
     * @return int
     */
    public function author_count_since( $user_id, $type, $since ) {
        $counts = $this->author_counts_since( [ $type ], [ (int) $user_id => (string) $since ] );

        return isset( $counts[ (int) $user_id ][ $type ] ) ? $counts[ (int) $user_id ][ $type ] : 0;
    }

    /**
     * How many posts of each type each user has since a date (any status but
     * trash / auto draft; '' or not a date: all time), in one read.
     *
     * @since WPUF_SINCE
     *
     * @param string[] $types Post types
     * @param string[] $since User id => Y-m-d H:i:s ('' or not a date: all time)
     *
     * @return array User id => [ post type => count ] (missing: 0)
     */
    public function author_counts_since( array $types, array $since ) {
        global $wpdb;

        $types = array_values( array_unique( array_filter( array_map( 'sanitize_key', $types ) ) ) );

        if ( ! $types || ! $since ) {
            return [];
        }

        $date    = new \WP_Date_Query( [] );
        $authors = [];

        foreach ( $since as $user_id => $from ) {
            $authors[] = false !== strtotime( $from )
                ? $wpdb->prepare( '( post_author = %d AND post_date >= %s )', $user_id, $date->build_mysql_datetime( $from, true ) )
                : $wpdb->prepare( 'post_author = %d', $user_id );
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the IN list holds only placeholders; the author clauses are prepared above.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_author, post_type, COUNT(*) AS posts FROM {$wpdb->posts} WHERE post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND post_status IN ( 'publish', 'pending', 'draft', 'future', 'private' ) AND ( " . implode( ' OR ', $authors ) . ' ) GROUP BY post_author, post_type', $types ) );
        // phpcs:enable

        $counts = [];

        foreach ( $rows as $row ) {
            $counts[ (int) $row->post_author ][ $row->post_type ] = (int) $row->posts;
        }

        return $counts;
    }

    /**
     * Create or update a submitted post (an `ID` updates it).
     *
     * @since WPUF_SINCE
     *
     * @param array $postarr Post fields, unslashed (slashed here, as wp_insert_post() expects)
     *
     * @return int|\WP_Error As wp_insert_post()
     */
    public function save_post( array $postarr ) {
        return wp_insert_post( wp_slash( $postarr ) );
    }
}
