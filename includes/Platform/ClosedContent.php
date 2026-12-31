<?php
/**
 * Keeps limited content closed while an older Pro is stopped.
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform;

/**
 * Keeps limited content closed while an older Pro is stopped.
 * It knows the three ways Pro limits a post: its own box, the View Control of its form and the categories of a
 * pack. A pack can only be checked by a running Pro, so what needs a pack stays closed for everybody but
 * administrators. Pro has the same rules for the other order of updating (Closed_Content, wpuf-pro#2113).
 * Shortcode::pro_restriction_fallback() closes the shortcodes.
 *
 * @since WPUF_SINCE
 */
class ClosedContent {

    /**
     * Whether the current user may read a post.
     *
     * @since WPUF_SINCE
     *
     * @param int $post_id Post id
     *
     * @return bool
     */
    public static function can_view( $post_id ) {
        $display = get_post_meta( $post_id, '_wpuf_res_display', true );

        if ( in_array( $display, [ 'loggedin', 'subscription' ], true )
            && ! self::is_open( 'subscription' === $display, 'loggedin' === $display ? (array) get_post_meta( $post_id, '_wpuf_res_loggedin', true ) : [] ) ) {
            return false;
        }

        // View Control in the settings of the form the post came through.
        $form_id  = (int) get_post_meta( $post_id, '_wpuf_form_id', true );
        $settings = $form_id ? get_post_meta( $form_id, 'wpuf_form_settings', true ) : [];
        $settings = is_array( $settings ) ? $settings : [];
        $by_role  = self::is_on( $settings['view_control_role_enabled'] ?? '' );
        $by_pack  = self::is_on( $settings['view_control_subscription_enabled'] ?? '' );
        $roles    = array_filter( (array) ( $settings['view_control_roles'] ?? [] ) );

        // Both switched on ask for both, and no role ticked refuses everybody.
        if ( ( $by_role || $by_pack ) && ! self::is_open( $by_pack || ! $roles, $by_pack ? [] : $roles ) ) {
            return false;
        }

        return ! self::is_pack_category( $post_id ) || self::is_open( true );
    }

    /**
     * Whether the post is in a category that a pack opens for its members.
     *
     * @param int $post_id Post id
     *
     * @return bool
     */
    private static function is_pack_category( $post_id ) {
        if ( ! self::is_on( get_option( 'wpuf_taxonomy_view_restrictions_enabled', 'no' ) ) ) {
            return false;
        }

        $limited = [];
        $packs   = get_posts(
            [
                'post_type'   => 'wpuf_subscription',
                'post_status' => 'publish',
                'numberposts' => -1,
                'fields'      => 'ids',
            ]
        );

        foreach ( $packs as $pack_id ) {
            $limited = array_merge( $limited, array_map( 'intval', array_filter( (array) get_post_meta( $pack_id, '_sub_view_allowed_term_ids', true ) ) ) );
        }

        $terms = $limited ? wp_get_object_terms( $post_id, array_values( get_taxonomies( [ 'hierarchical' => true ] ) ), [ 'fields' => 'ids' ] ) : [];

        return ! is_wp_error( $terms ) && (bool) array_intersect( $limited, $terms );
    }

    /**
     * Whether limited content is open for the current user.
     *
     * @param bool     $needs_pack Only members with a pack may read it
     * @param string[] $roles      Roles that may read it (none: every signed-in user)
     *
     * @return bool
     */
    private static function is_open( $needs_pack, array $roles = [] ) {
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }

        if ( ! is_user_logged_in() ) {
            return false;
        }

        $roles = array_filter( $roles );

        foreach ( $roles as $role ) {
            if ( current_user_can( $role ) ) {
                return true;
            }
        }

        return ! $needs_pack && ! $roles;
    }

    /**
     * Whether a stored switch is on, in every shape it was ever saved.
     *
     * @param mixed $value Stored value
     *
     * @return bool
     */
    private static function is_on( $value ) {
        return in_array( $value, [ true, 1, '1', 'on', 'yes', 'true' ], true );
    }
}
