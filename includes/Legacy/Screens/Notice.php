<?php

namespace WeDevs\Wpuf\Legacy\Screens;

use WeDevs\Wpuf\Admin\Ui_Switch;

/**
 * The classic screens' way back to the new design: a line in the WordPress
 * footer, as WP ERP's classic HR pages have (not shown while the site forces
 * the classic screens).
 *
 * @since WPUF_SINCE
 */
class Notice {

    /**
     * Put the footer line on this classic page.
     *
     * @since WPUF_SINCE
     *
     * @param string $slug Menu slug
     *
     * @return void
     */
    public static function footer( $slug ) {
        add_filter(
            'admin_footer_text',
            function () use ( $slug ) {
                return self::footer_text( $slug );
            },
            100
        );
    }

    /**
     * The footer line.
     *
     * @since WPUF_SINCE
     *
     * @param string $slug Menu slug
     *
     * @return string
     */
    public static function footer_text( $slug ) {
        $text = esc_html__( 'We have redesigned the User Frontend admin. The classic screens will be removed in a future version.', 'wp-user-frontend' );
        $url  = wpuf()->platform()->get( Ui_Switch::class )->switch_url( $slug, Ui_Switch::NEW_UI );

        // The screen's own arguments go along (e.g. the pack of the Subscribers list).
        if ( $url && isset( $_GET['post_ID'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view state.
            $url = add_query_arg( 'post_ID', absint( wp_unslash( $_GET['post_ID'] ) ), $url ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        if ( ! $url ) {
            return '<span class="wpuf-classic-footer">' . $text . '</span>';
        }

        return sprintf(
            '<span class="wpuf-classic-footer">%s <a href="%s" class="wpuf-classic-footer-switch" style="font-weight:600;text-decoration:underline;">%s</a></span>',
            $text,
            esc_url( $url ),
            esc_html__( 'Try the new design →', 'wp-user-frontend' )
        );
    }
}
