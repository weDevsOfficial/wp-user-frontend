<?php

namespace WeDevs\Wpuf\Legacy\Screens;

use WeDevs\Wpuf\Admin\Screens\Registry;
use WeDevs\Wpuf\Legacy\Admin\Admin_Form_Handler;

/**
 * Classic Post Forms screen: develop's Vue forms list (built forms-list.min.js)
 * with its template modal and list actions (ADR 0010). The form builder
 * (action=edit / add-new) is develop's Vue builder too.
 *
 * @since WPUF_SINCE
 */
class Post_Forms {

    /**
     * The builder requests of this page.
     *
     * @return bool
     */
    private function is_builder() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- view selection.
        $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

        return in_array( $action, [ 'edit', 'add-new' ], true );
    }

    /**
     * App routes the classic screen replaces: the list only (the builder stays new for now).
     *
     * @since WPUF_SINCE
     *
     * @param array $route App route
     *
     * @return bool
     */
    public function covers( array $route ) {
        return isset( $route['path'] ) && in_array( $route['path'], [ '/post-forms', '/post-forms/new', '/post-forms/:id/edit' ], true );
    }

    /**
     * Develop's load step (Menu::post_form_menu_action()).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function load() {
        if ( $this->is_builder() ) {
            $this->load_builder();

            return;
        }

        // develop's list actions (trash, restore, delete, duplicate) and their notices.
        new Admin_Form_Handler();

        /**
         * Backdoor for calling the menu hook.
         * This hook won't get translated even the site language is changed
         */
        do_action( 'wpuf_load_post_forms' );

        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ], 20 );
    }

    /**
     * Develop's builder: develop's Admin_Form::post_forms_builder_init() on
     * wpuf_load_post_forms (it creates the form on add-new, then the Vue
     * builder on edit). v5's own builder setup on that hook is taken off for
     * this request; develop's builder handles are registered first.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    private function load_builder() {
        $v5_builder = wpuf()->platform()->get( \WeDevs\Wpuf\Admin\Forms\Admin_Form::class );
        remove_action( 'wpuf_load_post_forms', [ $v5_builder, 'post_forms_builder_init' ] );

        $builder = new \WeDevs\Wpuf\Legacy\Admin\Post_Form_Builder();
        add_action( 'wpuf_load_post_forms', [ $builder, 'post_forms_builder_init' ] );

        /**
         * A classic builder request: add-ons swap their builder parts for the classic ones (Pro does).
         *
         * @since WPUF_SINCE
         *
         * @param string $post_type Form post type
         */
        do_action( 'wpuf_legacy_builder_load', 'wpuf_forms' );

        /** This action is documented in develop's includes/Admin/Menu.php */
        do_action( 'wpuf_load_post_forms' );

        add_action( 'admin_enqueue_scripts', [ Builder_Assets::class, 'register' ], 1 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_builder' ], 20 );
    }

    /**
     * What develop's builder page had besides the builder's own files: the
     * shared admin data, no v5-only helpers.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function enqueue_builder() {
        wp_dequeue_script( 'wpuf-dialog' );
        wp_dequeue_style( 'wpuf-dialog' );
        wp_enqueue_style( 'wpuf-admin' );
        wp_enqueue_style( 'wpuf-admin-form-builder' );
        wp_enqueue_script( 'wpuf-admin' );
        wp_localize_script( 'wpuf-admin', 'wpuf_admin_script', Assets::admin_script_data() );
    }

    /**
     * Develop's list assets and data (Menu::wpuf_post_forms_page()).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function enqueue() {
        require_once WPUF_INCLUDES . '/Legacy/functions/helpers.php';

        Assets::enqueue_common();

        // develop loads the builder's sheets on the list page too (admin/form-builder.css paints #wpcontent white).
        wp_enqueue_style( 'wpuf-legacy-admin-form-builder', WPUF_ASSET_URI . '/legacy/css/admin/form-builder.css', [], WPUF_VERSION );
        wp_enqueue_style( 'wpuf-legacy-form-builder', WPUF_ASSET_URI . '/legacy/css/wpuf-form-builder.css', [], WPUF_VERSION );
        wp_enqueue_style( 'wpuf-legacy-toastr', WPUF_ASSET_URI . '/legacy/vendor/toastr/toastr.min.css', [], WPUF_VERSION );
        wp_enqueue_style( 'wpuf-legacy-forms-list', WPUF_ASSET_URI . '/legacy/css/forms-list.min.css', [], WPUF_VERSION );
        wp_enqueue_script( 'wpuf-legacy-forms-list', WPUF_ASSET_URI . '/legacy/js/forms-list.min.js', [], WPUF_VERSION, true );

        // Check AI configuration status
        $ai_settings        = get_option( 'wpuf_ai', [] );
        $ai_provider        = isset( $ai_settings['ai_provider'] ) ? $ai_settings['ai_provider'] : '';
        $ai_model           = isset( $ai_settings['ai_model'] ) ? $ai_settings['ai_model'] : '';
        $provider_key_field = $ai_provider . '_api_key';
        $ai_api_key         = isset( $ai_settings[ $provider_key_field ] ) ? $ai_settings[ $provider_key_field ] : '';

        wp_localize_script(
            'wpuf-legacy-forms-list',
            'wpuf_forms_list',
            [
                'post_counts'            => wpuf_legacy_get_forms_counts_with_status(),
                'rest_nonce'             => wp_create_nonce( 'wp_rest' ),
                'rest_url'               => esc_url_raw( rest_url() ),
                'bulk_nonce'             => wp_create_nonce( 'bulk-post-forms' ),
                'template_nonce'         => wp_create_nonce( 'wpuf_create_from_template' ),
                'is_plain_permalink'     => empty( get_option( 'permalink_structure' ) ),
                'permalink_settings_url' => admin_url( 'options-permalink.php' ),
                'ai_configured'          => ! empty( $ai_provider ) && ! empty( $ai_api_key ) && ! empty( $ai_model ),
                'ai_settings_url'        => admin_url( 'admin.php?page=wpuf-settings#wpuf_ai' ),
            ]
        );
    }

    /**
     * Develop's list view and the template modal.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function render() {
        if ( $this->is_builder() ) {
            // develop's views/post-form.php
            do_action( 'wpuf_admin_form_builder_view' );

            return;
        }


        include WPUF_INCLUDES . '/Legacy/views/post-forms-list-table-view.php';

        $registry       = wpuf_get_post_form_templates();
        $pro_templates  = wpuf_get_pro_form_previews();
        $blank_form_url = admin_url( 'admin.php?page=wpuf-post-forms&action=add-new' );
        $action_name    = 'post_form_template';
        $footer_help    = sprintf(
            // translators: %s: mailto link
            __( 'Want a new integration? <a href="%s" target="_blank">Let us know</a>.', 'wp-user-frontend' ),
            'mailto:support@wedevs.com?subject=WPUF Custom Post Template Integration Request'
        );

        if ( ! $registry ) {
            return;
        }

        include WPUF_INCLUDES . '/Legacy/views/modal-v4.2.php';
    }
}
