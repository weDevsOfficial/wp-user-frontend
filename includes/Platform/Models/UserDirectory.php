<?php
/**
 * User directory model
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Models;

/**
 * A user directory (`wpuf_user_listing` post): its title, status and the
 * settings stored as JSON in `post_content` (the shape the free and Pro
 * directory shortcodes read).
 *
 * @since WPUF_SINCE
 */
class UserDirectory extends Model {

    /**
     * A model from a post.
     *
     * @since WPUF_SINCE
     *
     * @param \WP_Post $post Directory post
     *
     * @return static
     */
    public static function from_post( \WP_Post $post ) {
        $settings = json_decode( (string) $post->post_content, true );

        return new static(
            $post->ID,
            [
                'title'    => $post->post_title,
                'status'   => $post->post_status,
                'settings' => is_array( $settings ) ? $settings : [],
            ]
        );
    }

    /**
     * Title.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function get_title() {
        return (string) $this->get( 'title', '' );
    }

    /**
     * Post status.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function get_status() {
        return (string) $this->get( 'status', '' );
    }

    /**
     * Stored settings.
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function get_settings() {
        return (array) $this->get( 'settings', [] );
    }
}
