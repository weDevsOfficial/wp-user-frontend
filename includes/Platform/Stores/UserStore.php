<?php
/**
 * User store
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Stores;

use WeDevs\Wpuf\Platform\Contracts\DataStore;

/**
 * The user meta the frontend forms and the account read: profile fields
 * saved by registration / profile forms (meta under the field name), the
 * profile photo (`wpuf_profile_photo`) and the cover photo
 * (`wpuf_cover_photo`), both attachment ids.
 *
 * @since WPUF_SINCE
 */
class UserStore implements DataStore {

    /**
     * Meta keys.
     */
    const PROFILE_PHOTO = 'wpuf_profile_photo';
    const COVER_PHOTO   = 'wpuf_cover_photo';

    /**
     * Option bumped when users or roles change (the cached directory member counts).
     *
     * @since WPUF_SINCE
     */
    const COUNTS_VERSION = 'wpuf_ud_counts_version';

    /**
     * Whether a user exists.
     *
     * @since WPUF_SINCE
     *
     * @param int $id User id
     *
     * @return bool
     */
    public function exists( $id ) {
        return (bool) get_userdata( (int) $id );
    }

    /**
     * A user (DataStore).
     *
     * @since WPUF_SINCE
     *
     * @param int $id User id
     *
     * @return \WP_User|false
     */
    public function read( $id ) {
        return get_userdata( (int) $id );
    }

    /**
     * A user (DataStore).
     *
     * @since WPUF_SINCE
     *
     * @param int $id User id
     *
     * @return \WP_User|false
     */
    public function find( $id ) {
        return $this->read( $id );
    }

    /**
     * Users (get_users() arguments).
     *
     * @since WPUF_SINCE
     *
     * @param array $args get_users() arguments
     *
     * @return \WP_User[]
     */
    public function query( array $args = [] ) {
        return get_users( $args );
    }

    /**
     * How many users match (get_users() arguments).
     *
     * @since WPUF_SINCE
     *
     * @param array $args get_users() arguments
     *
     * @return int
     */
    public function count( array $args = [] ) {
        return count( get_users( array_merge( $args, [ 'fields' => 'ID' ] ) ) );
    }

    /**
     * How many users each directory lists, in ONE query for the whole page
     * of directories. Matches WP_User_Query's role filter (`role__in` is a
     * LIKE on the site's capabilities meta) and its `exclude`; a directory
     * with no roles (or `all`) counts every user of the site.
     *
     * @since WPUF_SINCE
     *
     * @param array[] $sets Key => [ 'roles' => string[], 'exclude' => int[], 'max' => int (<= 0: no cap) ]
     *
     * @return int[] Key => count
     */
    public function count_by_role_sets( array $sets ) {
        global $wpdb;

        if ( ! $sets ) {
            return [];
        }

        // One scan of every user's roles: kept until a user is added, deleted or changes role (COUNTS_VERSION).
        $cache_key = 'wpuf_ud_counts_' . md5( wp_json_encode( $sets ) . '|' . get_option( self::COUNTS_VERSION, '0' ) );
        $cached    = get_transient( $cache_key );

        if ( is_array( $cached ) ) {
            return $cached;
        }

        $columns = [];
        $values  = [];
        $keys    = array_keys( $sets );

        foreach ( array_values( $sets ) as $i => $set ) {
            $roles   = array_values( array_diff( array_map( 'sanitize_key', (array) ( $set['roles'] ?? [] ) ), [ '', 'all' ] ) );
            $exclude = array_values( array_filter( array_map( 'absint', (array) ( $set['exclude'] ?? [] ) ) ) );
            $where   = [];

            if ( $roles ) {
                $where[] = '(' . implode( ' OR ', array_fill( 0, count( $roles ), 'meta_value LIKE %s' ) ) . ')';

                foreach ( $roles as $role ) {
                    $values[] = '%' . $wpdb->esc_like( '"' . $role . '"' ) . '%';
                }
            }

            if ( $exclude ) {
                $where[] = 'user_id NOT IN (' . implode( ',', array_fill( 0, count( $exclude ), '%d' ) ) . ')';
                $values  = array_merge( $values, $exclude );
            }

            $columns[] = 'SUM(' . ( $where ? implode( ' AND ', $where ) : '1' ) . ') AS c' . $i;
        }

        $values[] = $wpdb->get_blog_prefix() . 'capabilities';

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery -- the columns hold only placeholders; one aggregate per page, not cached (counts change with every sign-up).
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . implode( ', ', $columns ) . " FROM {$wpdb->usermeta} WHERE meta_key = %s", $values ), ARRAY_A );
        // phpcs:enable

        $counts = [];

        foreach ( $keys as $i => $key ) {
            $count          = isset( $row[ 'c' . $i ] ) ? (int) $row[ 'c' . $i ] : 0;
            $max            = (int) ( $sets[ $key ]['max'] ?? 0 );
            $counts[ $key ] = $max > 0 ? min( $count, $max ) : $count;
        }

        set_transient( $cache_key, $counts, HOUR_IN_SECONDS );

        return $counts;
    }

    /**
     * One page of a user directory's members and how many match. The users
     * come with their meta in one query (WP_User_Query primes the meta cache
     * of `all` results) and their profile photos' attachments in one more,
     * so building the rows reads no further rows per member.
     *
     * @since WPUF_SINCE
     *
     * @param array $args WP_User_Query arguments (paging, roles, search, order)
     *
     * @return array { users: \WP_User[], total: int }
     */
    public function members( array $args ) {
        $query = $this->sorted_query(
            array_merge(
                $args,
                [
                    'fields'      => 'all',
                    'count_total' => true,
                ]
            )
        );
        $users = (array) $query->get_results();

        $this->prime_photos( $users );

        return [
            'users' => $users,
            'total' => (int) $query->get_total(),
        ];
    }

    /**
     * A user query that lists users without a value in the field they are sorted by
     * last, in both directions. WordPress leaves them out (`meta_key` is a condition too).
     *
     * @since WPUF_SINCE
     *
     * @param array $args WP_User_Query arguments
     *
     * @return \WP_User_Query
     */
    public function sorted_query( array $args ) {
        $orderby = $args['orderby'] ?? '';

        if ( empty( $args['meta_key'] ) || isset( $args['meta_value'] ) || ! in_array( $orderby, [ 'meta_value', 'meta_value_num' ], true ) ) {
            return new \WP_User_Query( $args );
        }

        $mine = wp_unique_id( 'wpuf_sort_' );
        $sort = static function ( $query ) use ( $args, $orderby, $mine ) {
            global $wpdb;

            // Another query of a callback of this hook is not ours.
            if ( $query->get( 'wpuf_sort' ) !== $mine ) {
                return;
            }

            $value = 'meta_value_num' === $orderby ? 'wpuf_sort.sort_value + 0' : 'wpuf_sort.sort_value';
            $order = 'DESC' === strtoupper( (string) ( $args['order'] ?? '' ) ) ? 'DESC' : 'ASC';

            // One row a user, also when the field is stored more than once.
            $query->query_from   .= $wpdb->prepare( " LEFT JOIN ( SELECT user_id, MIN( meta_value ) AS sort_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> '' GROUP BY user_id ) AS wpuf_sort ON wpuf_sort.user_id = {$wpdb->users}.ID", $args['meta_key'] );
            $query->query_orderby = "ORDER BY wpuf_sort.sort_value IS NULL ASC, {$value} {$order}, {$wpdb->users}.ID ASC";
        };

        $plain              = array_diff_key( $args, [ 'meta_key' => 1 ] );
        $plain['orderby']   = 'ID';
        $plain['wpuf_sort'] = $mine;

        add_action( 'pre_user_query', $sort );

        $query = new \WP_User_Query( $plain );

        remove_action( 'pre_user_query', $sort );

        return $query;
    }

    /**
     * Develop's cached Gravatar checks (`wpuf_gravatar_check_<md5 email>`:
     * yes / no / pending) of these users, read in one query (or from the
     * object cache, where transients live when there is one).
     *
     * @since WPUF_SINCE
     *
     * @param \WP_User[] $users Users
     *
     * @return array User id => 'yes' | 'no' | 'pending' | '' (never checked)
     */
    public function gravatar_states( array $users ) {
        global $wpdb;

        $states = [];
        $names  = [];

        foreach ( $users as $user ) {
            $name                = 'wpuf_gravatar_check_' . md5( $user->user_email );
            $states[ $user->ID ] = '';
            $names[ $name ][]    = $user->ID;
        }

        if ( ! $names ) {
            return $states;
        }

        if ( wp_using_ext_object_cache() ) {
            foreach ( $names as $name => $ids ) {
                foreach ( $ids as $id ) {
                    $states[ $id ] = (string) get_transient( $name );
                }
            }

            return $states;
        }

        $keys = [];

        foreach ( array_keys( $names ) as $name ) {
            $keys[] = '_transient_' . $name;
            $keys[] = '_transient_timeout_' . $name;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- one read for a page of members instead of a get_transient() each; the IN list holds only placeholders.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')', $keys ), OBJECT_K );
        // phpcs:enable

        foreach ( $names as $name => $ids ) {
            $value   = isset( $rows[ '_transient_' . $name ] ) ? (string) $rows[ '_transient_' . $name ]->option_value : '';
            $timeout = isset( $rows[ '_transient_timeout_' . $name ] ) ? (int) $rows[ '_transient_timeout_' . $name ]->option_value : 0;

            foreach ( $ids as $id ) {
                $states[ $id ] = $timeout && $timeout < time() ? '' : $value;
            }
        }

        return $states;
    }

    /**
     * Save a Gravatar check (develop's transient).
     *
     * @since WPUF_SINCE
     *
     * @param \WP_User $user  User
     * @param string   $state yes | no | pending
     * @param int      $ttl   Seconds
     *
     * @return void
     */
    public function set_gravatar_state( $user, $state, $ttl ) {
        set_transient( 'wpuf_gravatar_check_' . md5( $user->user_email ), $state, $ttl );
    }

    /**
     * Load the profile photo and cover attachments of these users at once.
     *
     * @since WPUF_SINCE
     *
     * @param \WP_User[] $users Users (meta already cached)
     *
     * @return void
     */
    public function prime_photos( array $users ) {
        $ids = [];

        foreach ( $users as $user ) {
            $ids[] = (int) get_user_meta( $user->ID, self::PROFILE_PHOTO, true );
            $ids[] = (int) get_user_meta( $user->ID, self::COVER_PHOTO, true );
        }

        $ids = array_values( array_unique( array_filter( $ids ) ) );

        if ( $ids ) {
            _prime_post_caches( $ids, false, true );
        }
    }

    /**
     * Forget the cached directory member counts (a user added, deleted or
     * given other roles).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public static function counts_changed() {
        update_option( self::COUNTS_VERSION, (string) microtime( true ), false );
    }

    /**
     * One user meta value as stored (get_user_meta() single).
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id User id
     * @param string $key     Meta key
     *
     * @return mixed
     */
    public function meta( $user_id, $key ) {
        return get_user_meta( $user_id, $key, true );
    }

    /**
     * The attachment id of a photo field: the profile photo field saves
     * under `wpuf_profile_photo`, avatar / cover fields under their name
     * (0 when none).
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id  User id
     * @param string $template Field template (avatar, profile_photo, cover_photo)
     * @param string $name     Field name
     *
     * @return int
     */
    public function photo_id( $user_id, $template, $name ) {
        return (int) $this->meta( $user_id, 'profile_photo' === $template ? self::PROFILE_PHOTO : $name );
    }

    /**
     * The cover photo attachment id the account header shows (0 when none).
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id User id
     *
     * @return int
     */
    public function cover_id( $user_id ) {
        return (int) $this->meta( $user_id, self::COVER_PHOTO );
    }

    /**
     * Store one user meta value.
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id User id
     * @param string $key     Meta key
     * @param mixed  $value   Value
     *
     * @return int|bool
     */
    public function set_meta( $user_id, $key, $value ) {
        return update_user_meta( $user_id, $key, $value );
    }

    /**
     * Remove one user meta value.
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id User id
     * @param string $key     Meta key
     *
     * @return bool
     */
    public function delete_meta( $user_id, $key ) {
        return delete_user_meta( $user_id, $key );
    }

    /**
     * The profile photo attachment id (0 when none).
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id User id
     *
     * @return int
     */
    public function profile_photo_id( $user_id ) {
        return (int) $this->meta( $user_id, self::PROFILE_PHOTO );
    }

    /**
     * Set or clear (0) the profile photo.
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id       User id
     * @param int $attachment_id Attachment id, 0 to remove
     *
     * @return void
     */
    public function set_profile_photo( $user_id, $attachment_id ) {
        if ( $attachment_id ) {
            $this->set_meta( $user_id, self::PROFILE_PHOTO, (int) $attachment_id );
        } else {
            $this->delete_meta( $user_id, self::PROFILE_PHOTO );
        }
    }

    /**
     * Set or clear (0) the cover photo.
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id       User id
     * @param int $attachment_id Attachment id, 0 to remove
     *
     * @return void
     */
    public function set_cover_photo( $user_id, $attachment_id ) {
        if ( $attachment_id ) {
            $this->set_meta( $user_id, self::COVER_PHOTO, (int) $attachment_id );
        } else {
            $this->delete_meta( $user_id, self::COVER_PHOTO );
        }
    }

    /**
     * Every row of one user meta key (get_user_meta() not single).
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id User id
     * @param string $key     Meta key
     *
     * @return array
     */
    public function meta_values( $user_id, $key ) {
        return get_user_meta( $user_id, $key, false );
    }

    /**
     * Users registered since a date and in the period before it (all users,
     * the admin Dashboard members tile).
     *
     * @since WPUF_SINCE
     *
     * @param string $start  Start of this period (GMT, Y-m-d H:i:s)
     * @param string $before Start of the period before (GMT, Y-m-d H:i:s)
     *
     * @return object|null current, previous
     */
    public function registered_counts( $start, $before ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_row( $wpdb->prepare( "SELECT SUM( user_registered >= %s ) AS current, SUM( user_registered >= %s AND user_registered < %s ) AS previous FROM {$wpdb->users}", $start, $before, $start ) );
    }

    /**
     * How many users wait for approval (`wpuf_user_status` pending).
     *
     * @since WPUF_SINCE
     *
     * @return int
     */
    public function pending_approval_count() {
        $query = new \WP_User_Query(
            [
                'meta_key'    => 'wpuf_user_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one count for the list notice.
                'meta_value'  => 'pending', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one count for the list notice.
                'fields'      => 'ID',
                'number'      => 1,
                'count_total' => true,
            ]
        );

        return (int) $query->get_total();
    }

    /**
     * Make a user the author of an uploaded photo.
     *
     * @since WPUF_SINCE
     *
     * @param int $attachment_id Attachment id
     * @param int $user_id       User id
     *
     * @return int|\WP_Error As wp_update_post()
     */
    public function own_attachment( $attachment_id, $user_id ) {
        return wp_update_post(
            [
                'ID'          => $attachment_id,
                'post_author' => $user_id,
            ]
        );
    }

    /**
     * Keep why a gateway sent the user back, for ten minutes.
     *
     * @since WPUF_SINCE
     *
     * @param int    $user_id User id
     * @param string $reason  What went wrong
     *
     * @return void
     */
    public function set_payment_error( $user_id, $reason ) {
        set_transient( 'wpuf_payment_error_' . $user_id, (string) $reason, 10 * MINUTE_IN_SECONDS );
    }

    /**
     * Why a gateway sent the user back ('' when nothing is kept).
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id User id
     *
     * @return string
     */
    public function payment_error( $user_id ) {
        return (string) get_transient( 'wpuf_payment_error_' . $user_id );
    }

    /**
     * Forget why a gateway sent the user back.
     *
     * @since WPUF_SINCE
     *
     * @param int $user_id User id
     *
     * @return void
     */
    public function delete_payment_error( $user_id ) {
        delete_transient( 'wpuf_payment_error_' . $user_id );
    }
}
