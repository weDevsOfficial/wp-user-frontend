<?php
/**
 * Plugin Name: WPUF e2e guest rate limits off
 * Description: TEST ONLY (never shipped). The e2e suite submits and uploads as a guest from one address for hours, so the guest limits of Rate_Limit::allow_guest() are turned off here; PHPUnit (UploadsRestTest) covers the limits themselves.
 *
 * @package WP_User_Frontend
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_filter(
    'wpuf_rate_limit',
    function ( $limit, $key ) {
        return 0 === strpos( (string) $key, 'guest_' ) ? 0 : $limit;
    },
    10,
    2
);
