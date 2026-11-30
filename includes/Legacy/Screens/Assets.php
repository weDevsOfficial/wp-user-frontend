<?php

namespace WeDevs\Wpuf\Legacy\Screens;

/**
 * Develop's common admin script and style for the classic screens
 * (develop's Admin::enqueue_common_scripts()), from assets/legacy.
 *
 * @since WPUF_SINCE
 */
class Assets {

    /**
     * Swap the new screens' shared admin files for develop's on a classic screen.
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public static function enqueue_common() {
        wp_dequeue_script( 'wpuf-admin' );
        wp_dequeue_style( 'wpuf-admin' );
        // The new screens' dialog and REST helpers: develop had neither.
        wp_dequeue_script( 'wpuf-dialog' );
        wp_dequeue_style( 'wpuf-dialog' );
        wp_dequeue_script( 'wpuf-rest' );
        // v5's copy of develop's subscriptions-old.js (it needs the two helpers above); the classic screens load develop's.
        wp_dequeue_script( 'wpuf-subscriptions' );

        // The new screens' sheets develop did not load, also when another sheet depends on them.
        add_filter( 'print_styles_array', [ self::class, 'drop_new_styles' ] );

        // develop's upload script and no new-screen helpers.
        wp_deregister_script( 'wpuf-upload' );
        wp_register_script( 'wpuf-upload', WPUF_ASSET_URI . '/legacy/js/upload.min.js', [ 'jquery', 'plupload-handlers', 'jquery-ui-sortable' ], WPUF_VERSION, true );
        add_filter(
            'print_scripts_array',
            function ( $handles ) {
                return array_values( array_diff( (array) $handles, [ 'wpuf-dialog', 'wpuf-rest' ] ) );
            }
        );

        wp_enqueue_style( 'wpuf-legacy-admin', WPUF_ASSET_URI . '/legacy/css/admin.css', [], WPUF_VERSION );
        wp_enqueue_style( 'wpuf-legacy-sweetalert2', WPUF_ASSET_URI . '/vendor/sweetalert2/sweetalert2.css', [], WPUF_VERSION );
        wp_enqueue_script( 'wpuf-legacy-sweetalert2', WPUF_ASSET_URI . '/vendor/sweetalert2/sweetalert2.js', [], WPUF_VERSION, true );
        wp_enqueue_script( 'wpuf-legacy-admin', WPUF_ASSET_URI . '/legacy/js/wpuf-admin.js', [ 'jquery' ], WPUF_VERSION, true );

        wp_localize_script( 'wpuf-legacy-admin', 'wpuf_admin_script', self::admin_script_data() );
    }

    /**
     * Develop's wpuf_admin_script data (Admin::enqueue_common_scripts()).
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public static function admin_script_data() {
        return [
			'ajaxurl'                      => admin_url( 'admin-ajax.php' ),
			'nonce'                        => wp_create_nonce( 'wpuf_nonce' ),
			'cleared_schedule_lock'        => __( 'Post lock has been cleared', 'wp-user-frontend' ),
			'asset_url'                    => WPUF_ASSET_URI,
			'admin_url'                    => admin_url(),
			'support_url'                  => esc_url( 'https://wedevs.com/contact/?utm_source=wpuf-subscription' ),
			'version'                      => WPUF_VERSION,
			'pro_version'                  => defined( 'WPUF_PRO_VERSION' ) ? WPUF_PRO_VERSION : '',
			'isProActive'                  => class_exists( 'WP_User_Frontend_Pro' ),
			'plan'                         => function_exists( 'wpuf_pro_current_plan' ) ? wpuf_pro_current_plan() : '',
			'protected_shortcodes'         => function_exists( 'wpuf_get_protected_shortcodes' ) ? wpuf_get_protected_shortcodes() : [],
			'protected_shortcodes_message' => sprintf(
				// translators: %1$s is the opening div tag, %2$s is the shortcode [wpuf-registration], %3$s is the opening strong tag, %4$s is the closing strong tag, %5$s is the closing div tag
				__( '%1$sThis post contains a sensitive short-code %2$s, that may allow others to sign-up with distinguished roles. If unsure, remove the short-code before publishing (recommended) %3$sas this may be exploited as a security vulnerability.%4$s', 'wp-user-frontend' ),
				'<div style="font-size: 1em; text-align: justify; color: darkgray">',
				'[wpuf-registration]',
				'<strong>',
				'</strong>',
				'</div>'
			),
			'upgradeUrl'                   => esc_url( 'https://wedevs.com/wp-user-frontend-pro/pricing/' ),
        ];
    }

    /**
     * Take the new screens' shared sheets off a classic page's print list.
     *
     * @since WPUF_SINCE
     *
     * @param string[] $handles Style handles to print
     *
     * @return string[]
     */
    public static function drop_new_styles( $handles ) {
        return array_values( array_diff( (array) $handles, [ 'wpuf-admin', 'wpuf-dialog', 'wpuf-forms-pro-utilities' ] ) );
    }
}
