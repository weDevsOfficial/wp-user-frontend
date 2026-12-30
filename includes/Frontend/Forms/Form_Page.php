<?php
/**
 * The page around a form
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend\Forms;

use WeDevs\Wpuf\Admin\Ui_Switch;
use WeDevs\Wpuf\Frontend\Renderer;
use WeDevs\Wpuf\Platform\Contracts\Hookable;
use WeDevs\Wpuf\Platform\UserDirectory\PageDisplay;
use WP_Post;

/**
 * "Page Display" of a post or registration form: the width of its page, and the
 * site header, site footer and page title left out. The builder shows the
 * settings; Frontend\Directory\Page_Frame applies them, as for a user directory.
 *
 * The toggles hide a part and do not show it: a form saved before them has none
 * stored, and a toggle that is not stored is off.
 *
 * @since WPUF_SINCE
 */
class Form_Page implements Hookable {

    /**
     * What a form stands in: its mount, or the message in its place (closed, log in first).
     */
    const ROOT = '.wpuf-frontend:is(.wpuf-form-root,.wpuf-form-gate)';

    /**
     * Toggle => the PageDisplay key it switches off.
     */
    const HIDES = [
        'hide_site_header' => 'page_header',
        'hide_site_footer' => 'page_footer',
        'hide_page_title'  => 'page_title',
    ];

    /**
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register_hooks() {
        add_filter( 'wpuf_form_builder_settings_display', [ $this, 'add_settings' ] );
        add_filter( 'wpuf_registration_form_builder_settings_display', [ $this, 'add_settings' ] );
    }

    /**
     * The settings of the builder's Display tab.
     *
     * @since WPUF_SINCE
     *
     * @param array $display Display tab
     *
     * @return array
     */
    public function add_settings( $display ) {
        // The classic design has no page settings: its builder would show them without effect.
        if ( Ui_Switch::is_classic_site() || ! is_array( $display ) || ! isset( $display['section'] ) || ! is_array( $display['section'] ) ) {
            return $display;
        }

        $display['section']['page_display'] = [
            'label'  => __( 'Page Display', 'wp-user-frontend' ),
            'desc'   => __( 'How the page with this form looks (form shortcode). The other pages of your site stay as your theme has them.', 'wp-user-frontend' ),
            'fields' => [
                'page_width'       => [
                    'label'     => __( 'Page Width', 'wp-user-frontend' ),
                    'type'      => 'select',
                    'default'   => 'theme',
                    'options'   => [
                        'theme'  => __( 'As your theme has it', 'wp-user-frontend' ),
                        'full'   => __( 'Full width', 'wp-user-frontend' ),
                        'custom' => __( 'A width of your own', 'wp-user-frontend' ),
                    ],
                    'help_text' => __( 'How wide the form is on its page.', 'wp-user-frontend' ),
                ],
                'page_max_width'   => [
                    'label'     => __( 'Widest, in Pixels', 'wp-user-frontend' ),
                    'type'      => 'number',
                    'default'   => PageDisplay::DEFAULTS['page_max_width'],
                    'min'       => PageDisplay::MIN_WIDTH,
                    'max'       => PageDisplay::MAX_WIDTH,
                    'help_text' => __( 'From 600 to 2400. On a narrower screen the form takes all of it.', 'wp-user-frontend' ),
                ],
                'hide_site_header' => [
                    'label'     => __( 'Hide the Site Header', 'wp-user-frontend' ),
                    'type'      => 'toggle',
                    'help_text' => __( 'Without the header, visitors have no site menu on this page.', 'wp-user-frontend' ),
                ],
                'hide_site_footer' => [
                    'label' => __( 'Hide the Site Footer', 'wp-user-frontend' ),
                    'type'  => 'toggle',
                ],
                'hide_page_title'  => [
                    'label'     => __( 'Hide the Page Title', 'wp-user-frontend' ),
                    'type'      => 'toggle',
                    'help_text' => __( 'The title your theme shows on the page. The form\'s own title has its own setting.', 'wp-user-frontend' ),
                ],
            ],
        ];

        return $display;
    }

    /**
     * The page display of the first form shortcode in a post that the new UI draws.
     *
     * @since WPUF_SINCE
     *
     * @param WP_Post  $post     Post
     * @param Renderer $renderer Whether the new UI draws the form
     *
     * @return array|null The keys of PageDisplay::DEFAULTS; null without such a form
     */
    public function display_in( WP_Post $post, Renderer $renderer ) {
        preg_match_all( '/' . get_shortcode_regex( [ 'wpuf_form', 'wpuf_profile' ] ) . '/', $post->post_content, $matches, PREG_SET_ORDER );

        foreach ( $matches as $found ) {
            $atts    = (array) shortcode_parse_atts( $found[3] );
            $form_id = absint( $atts['id'] ?? 0 );
            $is_post = 'wpuf_form' === $found[2];
            $part    = $is_post ? 'post_form' : ( 'profile' === ( $atts['type'] ?? '' ) ? 'profile' : 'registration' );

            // `[[wpuf_form]]` is text, not a form.
            if ( '[' !== $found[1] && $form_id && ( $is_post ? 'wpuf_forms' : 'wpuf_profile' ) === get_post_type( $form_id ) && $renderer->mounts( $part ) ) {
                return $this->display_of( $form_id );
            }
        }

        return null;
    }

    /**
     * The page display of a form, complete and typed.
     *
     * @param int $form_id Form id
     *
     * @return array
     */
    private function display_of( $form_id ) {
        $settings = wpuf_get_form_settings( $form_id );
        $settings = is_array( $settings ) ? $settings : []; // A form that was never saved has ''.
        $display  = array_intersect_key( $settings, array_flip( [ 'page_width', 'page_max_width' ] ) );

        foreach ( self::HIDES as $toggle => $part ) {
            $display[ $part ] = ! wpuf_is_checkbox_or_toggle_on( $settings[ $toggle ] ?? '' );
        }

        return PageDisplay::of( $display );
    }
}
