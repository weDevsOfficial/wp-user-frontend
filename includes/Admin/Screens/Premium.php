<?php
/**
 * Premium screen
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Admin\Screens;

/**
 * User Frontend > Premium (free only): the admin app route `#/premium`
 * (React app src/admin/apps/premium). The old `page=wpuf_premium` URL
 * redirects there.
 *
 * @since WPUF_SINCE
 */
class Premium extends Screen {

    /**
     * Menu slug
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function slug() {
        return 'wpuf_premium';
    }

    /**
     * Admin app route.
     *
     * @since WPUF_SINCE
     *
     * @return array[]
     */
    public function app_routes() {
        // Free only, like its menu row (Admin\Menu).
        if ( wpuf_is_pro_active() ) {
            return [];
        }

        return [
            [
                'id'             => 'premium',
                'path'           => '/premium',
                'title'          => __( 'Premium', 'wp-user-frontend' ),
                'app'            => 'premium',
                'boot'           => 'premium',
                'in_app'         => true,
                'menuLink'       => true,
                'notices'        => true,
                'container'      => 'wpuf-premium-root',
                'containerClass' => 'px-[20px]',
            ],
        ];
    }

    /**
     * The old page opens the route.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function app_route_for_request() {
        return '/premium';
    }

    /**
     * On the app page: the Premium app and the admin pages sheet.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function load_in_app() {
        wp_enqueue_style( 'wpuf-admin-pages' );
        wp_enqueue_script( 'wpuf-premium' );
    }

    /**
     * Window globals of the route.
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function app_globals() {
        return [
            'wpufPremium' => [
                'imageUrl' => WPUF_ASSET_URI . '/images/premium',
            ],
        ];
    }
}
