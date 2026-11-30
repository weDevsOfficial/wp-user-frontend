<?php

namespace WeDevs\Wpuf\Legacy\Screens;

use WeDevs\Wpuf\Admin\Ui_Switch;

/**
 * The bar on top of a classic screen: it says the screen is classic and will be
 * removed, and links back to the new design (not shown while the site forces
 * the classic screens).
 *
 * @since WPUF_SINCE
 */
class Notice {

    /**
     * Print the notice for a classic screen.
     *
     * @since WPUF_SINCE
     *
     * @param string $slug Menu slug
     *
     * @return void
     */
    public static function render( $slug ) {
        $url = wpuf()->platform()->get( Ui_Switch::class )->switch_url( $slug, Ui_Switch::NEW_UI );

        // The screen's own arguments go along (e.g. the pack of the Subscribers list).
        if ( $url && isset( $_GET['post_ID'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view state.
            $url = add_query_arg( 'post_ID', absint( wp_unslash( $_GET['post_ID'] ) ), $url ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        ?>
        <div class="notice notice-info wpuf-classic-screen-notice" style="display:flex;align-items:center;gap:12px;justify-content:space-between;margin:12px 0;">
            <p>
                <?php esc_html_e( 'You are using the classic screen. It will be removed in a future version of WP User Frontend.', 'wp-user-frontend' ); ?>
            </p>
            <?php if ( $url ) : ?>
                <p><a class="button button-primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Switch to the new design', 'wp-user-frontend' ); ?></a></p>
            <?php endif; ?>
        </div>
        <?php
    }
}
