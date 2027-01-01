<?php
/**
 * Finds the user directory a page shows
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend\Directory;

use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;
use WP_Post;

/**
 * Which directory a shortcode or a post shows, and which member the URL asks
 * for. Shared by the shortcode (Frontend_User_Directory) and the page around
 * it (Page_Frame). No hooks.
 *
 * @since WPUF_SINCE
 */
class Directory_Finder {

    /**
     * Shortcode tags.
     *
     * @since WPUF_SINCE
     */
    const TAGS = [ 'wpuf_user_listing', 'wpuf_user_listing_id' ];

    /**
     * @var DirectoryService
     */
    private $directories;

    /**
     * @var MemberService
     */
    private $members;

    /**
     * @since WPUF_SINCE
     *
     * @param DirectoryService $directories Directories
     * @param MemberService    $members     Members
     */
    public function __construct( DirectoryService $directories, MemberService $members ) {
        $this->directories = $directories;
        $this->members     = $members;
    }

    /**
     * The directory a shortcode shows: its id; free's id-less shortcode
     * shows the first directory, Pro's id-less (legacy) one stays PHP.
     *
     * @since WPUF_SINCE
     *
     * @param string $tag  Tag
     * @param array  $atts Attributes
     *
     * @return int
     */
    public function shortcode_id( $tag, array $atts ) {
        if ( 'wpuf_user_listing_id' === $tag ) {
            return absint( $atts ? reset( $atts ) : 0 );
        }

        if ( ! empty( $atts['id'] ) ) {
            return absint( $atts['id'] );
        }

        return $this->directories->is_pro() ? 0 : $this->members->first_id();
    }

    /**
     * The directory of every directory shortcode in a post, in order; 0 for one without.
     *
     * @since WPUF_SINCE
     *
     * @param WP_Post $post Post
     *
     * @return int[]
     */
    public function ids_in( WP_Post $post ) {
        preg_match_all( '/' . get_shortcode_regex( self::TAGS ) . '/', $post->post_content, $matches, PREG_SET_ORDER );

        return array_map(
            function ( $found ) {
                return $this->shortcode_id( $found[2], (array) shortcode_parse_atts( $found[3] ) );
            },
            $matches
        );
    }

    /**
     * Settings of every directory shortcode in a post, in order; null for one
     * that shows no published directory.
     *
     * @since WPUF_SINCE
     *
     * @param WP_Post $post Post
     *
     * @return array[]
     */
    public function settings_in( WP_Post $post ) {
        return array_map(
            function ( $id ) {
                return $id ? $this->members->settings( $id ) : null;
            },
            $this->ids_in( $post )
        );
    }

    /**
     * The member asked for in the URL: the pretty `/<page>/<member>/`
     * query var, or develop's `?wpuf_user=` (free) / `?user_id=`,
     * `?username=`, `?user=`, `?id=` (Pro).
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function profile_key() {
        $key = (string) get_query_var( 'wpuf_user_profile' );

        if ( '' !== $key ) {
            return $key;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- public, read-only view state from the URL.
        foreach ( [ 'wpuf_user', 'user_id', 'username', 'user', 'id' ] as $param ) {
            if ( isset( $_GET[ $param ] ) && is_scalar( $_GET[ $param ] ) && '' !== $_GET[ $param ] ) {
                return sanitize_text_field( wp_unslash( $_GET[ $param ] ) );
            }
        }
        // phpcs:enable

        return '';
    }
}
