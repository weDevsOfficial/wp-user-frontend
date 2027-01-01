<?php

namespace WeDevs\Wpuf;

/**
 * The icons a form field or an About field can have: Font Awesome, and Lucide and
 * Hugeicons of the new UI's pickers (assets/css/icons/). The classic UI does not offer
 * those two, and shows the ones picked in the new UI.
 *
 * An icon is saved as its class names, so every place that prints `<i class="...">`
 * shows it. A set's stylesheet is loaded only where one of its icons shows.
 *
 * @since WPUF_SINCE
 */
class Icon_Sets {

    /**
     * Sets with a stylesheet of their own, as in `wpuf-icon-<set>-<name>`.
     *
     * @var string[]
     */
    const SETS = [ 'lucide', 'hugeicons' ];

    /**
     * Whether a saved icon is one of Lucide or Hugeicons.
     *
     * @since WPUF_SINCE
     *
     * @param string $icon Saved icon.
     *
     * @return bool
     */
    public static function has( $icon ) {
        return 1 === preg_match( '/^wpuf-icon-(' . implode( '|', self::SETS ) . ')-[a-z0-9-]+$/', (string) $icon );
    }

    /**
     * Load the stylesheets of the sets whose icons show.
     *
     * @since WPUF_SINCE
     *
     * @param string|array $shown Saved icon, or data with some in it (a form's schema, a directory's settings).
     *
     * @return void
     */
    public static function enqueue( $shown ) {
        foreach ( self::styles( $shown ) as $handle => $url ) {
            wp_enqueue_style( $handle, $url, [], WPUF_VERSION );
        }
    }

    /**
     * The stylesheets of the sets whose icons show.
     *
     * @since WPUF_SINCE
     *
     * @param string|array $shown Saved icon, or data with some in it.
     *
     * @return array<string, string> Handle => URL
     */
    public static function styles( $shown ) {
        $styles = [];
        $text   = is_array( $shown ) ? (string) wp_json_encode( self::without_hidden( $shown ) ) : (string) $shown;

        // Also an icon in a label, help text or HTML field, or printed by a hook.
        if ( preg_match( '/\bfa-[a-z0-9]/', $text ) ) {
            $styles['wpuf-font-awesome'] = WPUF_ASSET_URI . '/vendor/font-awesome/css/all.min.css';
        }

        foreach ( self::SETS as $set ) {
            if ( false !== strpos( $text, 'wpuf-icon-' . $set . '-' ) ) {
                $styles[ 'wpuf-icons-' . $set ] = WPUF_ASSET_URI . '/css/icons/' . $set . '.css';
            }
        }

        return $styles;
    }

    /**
     * A field keeps its icon when "Show Icon" is off: leave those out.
     *
     * @param array $data Data
     *
     * @return array
     */
    private static function without_hidden( array $data ) {
        if ( isset( $data['field_icon'], $data['show_icon'] ) && ! wpuf_is_checkbox_or_toggle_on( $data['show_icon'] ) ) {
            unset( $data['field_icon'] );
        }

        return array_map(
            function ( $value ) {
                return is_array( $value ) ? self::without_hidden( $value ) : $value;
            }, $data
        );
    }
}
