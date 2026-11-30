<?php

namespace WeDevs\Wpuf\Legacy;

/**
 * What the classic screens need outside their own page load: the classic
 * Settings form posting to options.php, the classic Tools import (admin-ajax)
 * and its JSON upload. Hooked on admin_init by Admin\Ui_Switch (ADR 0010).
 *
 * @since WPUF_SINCE
 */
class Bootstrap {

    /**
     * @since WPUF_SINCE
     *
     * @return void
     */
    public static function admin_init() {
        Screens\Settings::register_for_save();

        if ( ! wp_doing_ajax() ) {
            return;
        }

        if ( ! has_action( 'wp_ajax_wpuf_import_forms' ) ) {
            add_action( 'wp_ajax_wpuf_import_forms', [ Admin\Tools_Ajax::class, 'import_forms' ] );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only decides whether to load the JSON upload filters; WordPress checks the upload nonce.
        $type = isset( $_POST['action'], $_POST['type'] ) && 'upload-attachment' === $_POST['action'] ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';

        // The classic Tools import uploads its JSON through the media uploader (type wpuf-form-uploader).
        if ( 'wpuf-form-uploader' === $type ) {
            new Admin\Admin_Tools();
        }
    }
}
