<?php
/**
 * Partial entry model
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Models;

/**
 * A half-filled form a visitor left (wpuf-pro#2057): the form, the visitor
 * (user id, 0 for a guest), the saved values by field name, the step, and
 * when it was saved and expires.
 *
 * @since WPUF_SINCE
 */
class PartialEntry extends Model {

    /**
     * Build from the stored post and its meta.
     *
     * @since WPUF_SINCE
     *
     * @param \WP_Post $post Stored `wpuf_partial` post
     *
     * @return self
     */
    public static function from_post( $post ) {
        $values = get_post_meta( $post->ID, '_wpuf_progress_values', true );

        return new self(
            $post->ID,
            [
                'form_id' => (int) $post->post_parent,
                'user_id' => (int) $post->post_author,
                'values'  => is_array( $values ) ? $values : [],
                'step'    => (int) get_post_meta( $post->ID, '_wpuf_progress_step', true ),
                'expires' => (int) get_post_meta( $post->ID, '_wpuf_progress_expires', true ),
                'updated' => $post->post_modified_gmt,
            ]
        );
    }

    /**
     * The form it belongs to.
     *
     * @since WPUF_SINCE
     *
     * @return int
     */
    public function form_id() {
        return (int) $this->get( 'form_id', 0 );
    }

    /**
     * The visitor's user id (0 for a guest).
     *
     * @since WPUF_SINCE
     *
     * @return int
     */
    public function user_id() {
        return (int) $this->get( 'user_id', 0 );
    }

    /**
     * Saved values by field name.
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function values() {
        return (array) $this->get( 'values', [] );
    }

    /**
     * The step the visitor was on (0 = first).
     *
     * @since WPUF_SINCE
     *
     * @return int
     */
    public function step() {
        return (int) $this->get( 'step', 0 );
    }

    /**
     * Unix time it expires.
     *
     * @since WPUF_SINCE
     *
     * @return int
     */
    public function expires() {
        return (int) $this->get( 'expires', 0 );
    }

    /**
     * Last save (GMT, MySQL format).
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function updated() {
        return (string) $this->get( 'updated', '' );
    }
}
