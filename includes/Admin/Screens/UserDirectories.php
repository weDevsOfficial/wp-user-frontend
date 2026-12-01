<?php
/**
 * User Directories screen
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Admin\Screens;

use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;

/**
 * User Frontend > User Directories in the new UI: the admin app routes
 * `#/user-directories` (list) and `#/user-directories/new|:id/edit` (one
 * setup page) on Platform\REST\Controllers\UserDirectoriesController. The
 * menu page is added by the User Directory module (free, or Pro's), which
 * hands its load and render to the screen registry; a classic site keeps
 * develop's page (Ui_Switch).
 *
 * @since WPUF_SINCE
 */
class UserDirectories extends Screen {

    /**
     * Menu slug
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function slug() {
        return 'wpuf_userlisting';
    }

    /**
     * The menu page's capability (develop).
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function capability() {
        return 'manage_options';
    }

    /**
     * The admin app routes.
     *
     * @since WPUF_SINCE
     *
     * @return array[]
     */
    public function app_routes() {
        $in_app = $this->service()->available();
        $shared = [
            'app'            => 'user-directories',
            'boot'           => 'user_directories',
            'in_app'         => $in_app,
            'container'      => 'wpuf-user-directories-root',
            'containerClass' => 'px-[20px]',
        ];

        return [
            $shared + [
                'id'       => 'user-directories',
                'path'     => '/user-directories',
                'title'    => __( 'User Directories', 'wp-user-frontend' ),
                'menuLink' => true,
                'notices'  => true,
                'page'     => 'admin.php?page=wpuf_userlisting',
            ],
            $shared + [
                'id'       => 'user-directory-new',
                'path'     => '/user-directories/new',
                'title'    => __( 'Set up your Directory', 'wp-user-frontend' ),
                'menuPath' => '/user-directories',
                'page'     => 'admin.php?page=wpuf_userlisting',
            ],
            $shared + [
                'id'       => 'user-directory-edit',
                'path'     => '/user-directories/:id/edit',
                'title'    => __( 'Set up your Directory', 'wp-user-frontend' ),
                'menuPath' => '/user-directories',
                'page'     => 'admin.php?page=wpuf_userlisting',
            ],
        ];
    }

    /**
     * The old page opens the list route.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function app_route_for_request() {
        return $this->service()->available() ? '/user-directories' : '';
    }

    /**
     * Assets of the app routes.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function load_in_app() {
        wp_enqueue_style( 'wpuf-admin-pages' );
        wp_enqueue_script( 'wpuf-user-directories' );
        // Pro's About tab: icon picker preview and image upload.
        wp_enqueue_style( 'wpuf-font-awesome' );

        if ( $this->service()->is_pro() ) {
            wp_enqueue_media();
        }

        /** This action is documented in modules/user-directory/Admin_Menu.php */
        do_action( 'wpuf_ud_admin_scripts_enqueued', 'wpuf-user-directories' );
    }

    /**
     * What the routes need up front (directories load from REST).
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function app_globals() {
        if ( ! $this->service()->available() ) {
            return [];
        }

        return [
            'wpufUserDirectories' => [
                'options'   => $this->service()->options(),
                'canCreate' => ! $this->service()->reached_limit(),
                'docsUrl'   => 'https://wedevs.com/docs/wp-user-frontend-pro/modules/user-listing-profile/',
            ],
        ];
    }

    /**
     * @return DirectoryService
     */
    private function service() {
        return wpuf()->platform()->get( DirectoryService::class );
    }
}
