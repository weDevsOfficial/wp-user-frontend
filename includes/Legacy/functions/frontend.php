<?php

// Classic UI (ADR 0010): develop's frontend helper functions (4.3.x), renamed wpuf_legacy_*. Removed with the classic UI.

/**
 * Include a template file
 *
 * Looks up first on the theme directory, if not found
 * lods from plugins folder (develop's wpuf_load_template(), reading the classic templates).
 *
 * @since 1.0.0
 *
 * @param string $file file name or path to file
 * @param array  $args template arguments
 */
function wpuf_legacy_load_template( $file, $args = [] ) {
    //phpcs:ignore
    if ( $args && is_array( $args ) ) {
        extract( $args );
    }

    $child_theme_dir  = get_stylesheet_directory() . '/wpuf/';
    $parent_theme_dir = get_template_directory() . '/wpuf/';
    $wpuf_dir         = WPUF_INCLUDES . '/Legacy/root/templates/';

    if ( file_exists( $child_theme_dir . $file ) ) {
        include $child_theme_dir . $file;
    } elseif ( file_exists( $parent_theme_dir . $file ) ) {
        include $parent_theme_dir . $file;
    } elseif ( file_exists( $wpuf_dir . $file ) ) {
        include $wpuf_dir . $file;
    }
}
