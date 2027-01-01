<?php
/**
 * Dashboard screen
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Admin\Screens;

use WeDevs\Wpuf\Admin\Ui_Switch;

/**
 * User Frontend > Dashboard (new UI only): the admin app route `#/dashboard`
 * (React app src/admin/apps/dashboard), the app's landing route. Its data
 * comes from `wpuf/v1/admin/dashboard`. A site on the classic UI has no
 * Dashboard (its menu row and route are not added).
 *
 * @since WPUF_SINCE
 */
class Dashboard extends Screen {

    /**
     * Menu slug
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function slug() {
        return 'wpuf-dashboard';
    }

    /**
     * Admin app route.
     *
     * @since WPUF_SINCE
     *
     * @return array[]
     */
    public function app_routes() {
        if ( Ui_Switch::is_classic_site() ) {
            return [];
        }

        return [
            [
                'id'             => 'dashboard',
                'path'           => '/dashboard',
                'title'          => __( 'Dashboard', 'wp-user-frontend' ),
                'app'            => 'dashboard',
                'boot'           => 'dashboard',
                'in_app'         => true,
                'menuLink'       => true,
                'notices'        => true,
                'container'      => 'wpuf-dashboard-root',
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
        return '/dashboard';
    }

    /**
     * On the app page: the Dashboard app and the admin pages sheet.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function load_in_app() {
        wp_enqueue_style( 'wpuf-admin-pages' );
        wp_enqueue_script( 'wpuf-dashboard' );
    }
}
