<?php

namespace WeDevs\Wpuf\Legacy\Screens;

use WeDevs\Wpuf\Legacy\Admin\Admin_Tools;

/**
 * Classic Tools screen: develop's User Frontend > Tools page (tabs Tools,
 * Import, Export, Shortcodes), copied as it was (ADR 0010).
 *
 * @since WPUF_SINCE
 */
class Tools {

    /**
     * @var Admin_Tools|null
     */
    private $tools = null;

    /**
     * Develop's load step (Menu::enqueue_tools_script()).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function load() {
        // Its constructor hooks the Tools actions on wpuf_load_tools, as develop's container did.
        $this->tools = new Admin_Tools();

        /**
         * Backdoor for calling the menu hook.
         * This hook won't get translated even the site language is changed
         */
        do_action( 'wpuf_load_tools' );

        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ], 20 );
    }

    /**
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function enqueue() {
        Assets::enqueue_common();

        wp_enqueue_media(); // for uploading JSON

        wp_enqueue_script( 'wpuf-legacy-vue', WPUF_ASSET_URI . '/legacy/vendor/vue/vue.min.js', [], '2.2.4', true );
        wp_enqueue_script( 'wpuf-legacy-admin-tools', WPUF_ASSET_URI . '/legacy/js/wpuf-admin-tools.js', [ 'jquery', 'wpuf-legacy-vue' ], WPUF_VERSION, true );

        wp_localize_script(
            'wpuf-legacy-admin-tools',
            'wpuf_admin_tools',
            [
                'url'   => [
                    'ajax' => admin_url( 'admin-ajax.php' ),
                ],
                'nonce' => wp_create_nonce( 'wpuf_admin_tools' ),
                'i18n'  => [
                    'wpuf_import_forms'      => __( 'WPUF Import Forms', 'wp-user-frontend' ),
                    'add_json_file'          => __( 'Add JSON file', 'wp-user-frontend' ),
                    'could_not_import_forms' => __( 'Could not import forms.', 'wp-user-frontend' ),
                ],
            ]
        );
    }

    /**
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function render() {
        Notice::render( 'wpuf_tools' );

        $wpuf_legacy_tools = $this->tools ? $this->tools : new Admin_Tools();

        include WPUF_INCLUDES . '/Legacy/views/tools.php';
    }
}
