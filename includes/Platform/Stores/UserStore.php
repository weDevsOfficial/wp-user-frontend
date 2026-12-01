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

        return $counts;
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
}
