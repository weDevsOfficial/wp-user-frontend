<?php

namespace WeDevs\Wpuf\Legacy\Screens;

use WeDevs\Wpuf\Modules\User_Directory\User_Directory;

/**
 * Classic User Directories screen (ADR 0010): develop's free React page,
 * the free User Directory module's own Admin_Menu as it was. Pro swaps in
 * its own classic screen (Pro's page) through `wpuf_admin_ui_screens`.
 *
 * @since WPUF_SINCE
 */
class User_Directories {

    /**
     * Develop's load step (Admin_Menu::enqueue_scripts() on `load-{hook}`).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function load() {
        $menu = $this->menu();

        // After develop's common admin files (Ui_Switch, priority 30): the page reads their wpuf_admin_script.
        if ( $menu ) {
            add_action( 'admin_enqueue_scripts', [ $menu, 'enqueue_scripts' ], 31 );
        }
    }

    /**
     * Develop's page (Admin_Menu::render_page()).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function render() {
        $menu = $this->menu();

        if ( $menu ) {
            $menu->render_page();
        }
    }

    /**
     * The free module's menu object.
     *
     * @return \WeDevs\Wpuf\Modules\User_Directory\Admin_Menu|null
     */
    private function menu() {
        if ( ! class_exists( User_Directory::class, false ) ) {
            return null;
        }

        $module = User_Directory::get_instance();

        return is_object( $module->admin_menu ) ? $module->admin_menu : null;
    }
}
