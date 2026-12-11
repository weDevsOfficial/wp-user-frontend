<?php

namespace WeDevs\Wpuf\Legacy\Admin;

use WP_Error;
use WP_Http;

/**
 * The classic Tools screen's form import (develop's admin/class-admin-settings.php
 * import_forms(), wp_ajax_wpuf_import_forms). The new Tools screen imports
 * through wpuf/v1 REST; this action exists only for the classic screen (ADR 0010).
 *
 * @since WPUF_SINCE
 */
class Tools_Ajax {

    /**
     * Ajax handler to import WPUF form (develop's code as it was).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public static function import_forms() {
        check_ajax_referer( 'wpuf_admin_tools' );

        if ( ! current_user_can( wpuf_admin_role() ) ) {
            wp_send_json_error( __( 'You do not have sufficient permissions to do this action', 'wp-user-frontend' ) );
        }

        if ( ! isset( $_POST['file_id'] ) ) {
            wp_send_json_error(
                new WP_Error( 'wpuf_ajax_import_forms_error', __( 'Missing file_id param', 'wp-user-frontend' ) ),
                WP_Http::BAD_REQUEST
            );
        }

        $file_id = absint( wp_unslash( $_POST['file_id'] ) );
        $file    = get_attached_file( $file_id );

        if ( empty( $file ) ) {
            wp_send_json_error(
                new WP_Error( 'wpuf_ajax_import_forms_error', __( 'JSON file not found', 'wp-user-frontend' ) ),
                WP_Http::NOT_FOUND
            );
        }

        $filetype = wp_check_filetype( $file, [ 'json' => 'application/json' ] );

        if ( ! isset( $filetype['type'] ) || 'application/json' !== $filetype['type'] ) {
            wp_send_json_error(
                new WP_Error( 'wpuf_ajax_import_forms_error', __( 'Provided file is not a JSON file.', 'wp-user-frontend' ) ),
                WP_Http::UNSUPPORTED_MEDIA_TYPE
            );
        }

        $imported = Admin_Tools::import_json_file( $file );

        if ( is_wp_error( $imported ) ) {
            wp_send_json_error( $imported, WP_Http::UNPROCESSABLE_ENTITY );
        }

        wp_send_json_success(
            [
                'message' => __( 'Forms imported successfully.', 'wp-user-frontend' ),
            ]
        );
    }
}
