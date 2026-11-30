<?php

namespace WeDevs\Wpuf\Legacy\Screens;

/**
 * Classic Subscribers screen: develop's subscribers list of a pack, copied as it was (ADR 0010).
 *
 * @since WPUF_SINCE
 */
class Subscribers {

    /**
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function load() {
        add_action( 'admin_enqueue_scripts', [ Assets::class, 'enqueue_common' ], 20 );
    }

    /**
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function render() {
        Notice::render( 'wpuf_subscribers' );

        include WPUF_INCLUDES . '/Legacy/views/subscribers.php';
    }
}
