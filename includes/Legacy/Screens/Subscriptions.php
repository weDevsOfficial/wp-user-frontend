<?php

namespace WeDevs\Wpuf\Legacy\Screens;

use WeDevs\Wpuf\Legacy\Admin\Subscription_Schema;

/**
 * Classic Subscriptions screen: develop's Vue subscriptions app (built
 * subscriptions.min.js / subscriptions.min.css), with develop's localized
 * schema. It talks to the same wpuf/v1/wpuf_subscription REST routes as the
 * new screen (ADR 0010).
 *
 * @since WPUF_SINCE
 */
class Subscriptions {

    /**
     * Develop's load step (Menu::subscription_menu_action() + Admin_Subscription listeners).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function load() {
        /**
         * Backdoor for calling the menu hook.
         * This hook won't get translated even the site language is changed
         */
        do_action( 'wpuf_load_subscription_page' );

        add_action( 'in_admin_header', 'wpuf_remove_admin_notices' );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ], 20 );
    }

    /**
     * Develop's Admin_Subscription::enqueue_admin_scripts().
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function enqueue() {
        Assets::enqueue_common();

        // wpuf_load_subscription_page also enqueues the new React app (Admin_Subscription): not here.
        wp_dequeue_script( 'wpuf-subscriptions-screen' );
        wp_dequeue_script( 'wpuf-admin-subscriptions' );
        wp_dequeue_style( 'wpuf-subscriptions-screen' );

        $schema = new Subscription_Schema();

        wp_enqueue_script( 'wpuf-legacy-admin-subscriptions', WPUF_ASSET_URI . '/legacy/js/subscriptions.min.js', [], WPUF_VERSION, true );
        wp_enqueue_script( 'wpuf-legacy-subscriptions', WPUF_ASSET_URI . '/legacy/js/subscriptions-old.js', [ 'jquery' ], WPUF_VERSION, true );
        wp_enqueue_style( 'wpuf-legacy-admin-subscriptions', WPUF_ASSET_URI . '/legacy/css/admin/subscriptions.min.css', [], WPUF_VERSION );

        wp_localize_script(
            'wpuf-legacy-admin-subscriptions',
            'wpufSubscriptions',
            [
                'version'         => WPUF_VERSION,
                'assetUrl'        => WPUF_ASSET_URI,
                'siteUrl'         => site_url(),
                'currencySymbol'  => wpuf_get_currency( 'symbol' ),
                'supportUrl'      => esc_url( 'https://wedevs.com/contact/?utm_source=wpuf-subscription' ),
                'isProActive'     => class_exists( 'WP_User_Frontend_Pro' ),
                'upgradeUrl'      => esc_url( 'https://wedevs.com/wp-user-frontend-pro/pricing/?utm_source=wpuf-subscription' ),
                'nonce'           => wp_create_nonce( 'wp_rest' ),
                'rest_url'        => esc_url_raw( rest_url() ),
                'sections'        => $schema->get_sections(),
                'subSections'     => $schema->get_sub_sections(),
                'fields'          => $schema->get_fields(),
                'dependentFields' => $schema->get_dependent_fields(),
                'perPage'         => apply_filters( 'wpuf_subscription_per_page', 9 ),
            ]
        );
    }

    /**
     * Develop's views/subscriptions.php, with the classic notice.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function render() {
        ?>
        <div id="wpuf-subscription-page" class="wpuf-pr-[20px]">
            <noscript>
                <strong>
                    <?php esc_html_e( "We're sorry but this page doesn't work properly without JavaScript. Please enable it to continue.", 'wp-user-frontend' ); ?>
                </strong>
            </noscript>

            <h2><?php esc_html_e( 'Loading', 'wp-user-frontend' ); ?>...</h2>
        </div>
        <?php
    }
}
