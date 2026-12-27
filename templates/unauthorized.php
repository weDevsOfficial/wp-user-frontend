<?php

if ( empty( $message ) ) {
    $msg = '<div class="wpuf-message">' . sprintf( 
        // translators: %s: is permalink
        __( 'This page is restricted. Please %s to view this page.', 'wp-user-frontend' ), wp_loginout( get_permalink(), false ) ) . '</div>';
    echo wp_kses_post( apply_filters( 'wpuf_account_unauthorized', $msg ) );
} else {
    echo wp_kses_post( $message );
}
