<?php
/**
 * User directory colour settings
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\UserDirectory;

/**
 * The colours of a directory and its profiles, with the choices of Settings >
 * Appearance: the plugin's own (black), the theme's, or picked ones. Never
 * saved: the plugin's own. Frontend\Directory\Color_Style turns them into CSS.
 *
 * @since WPUF_SINCE
 */
class DirectoryColors {

    /**
     * Stored keys and what a directory without them does; an empty colour keeps the plugin's own.
     */
    const DEFAULTS = [
        'color_source'       => 'default',
        'primary_color'      => '',
        'primary_text_color' => '',
        'text_color'         => '',
        'muted_color'        => '',
        'border_color'       => '',
        'background_color'   => '',
    ];

    const SOURCES = [ 'default', 'theme', 'custom' ];

    /**
     * The colours of a directory, complete and typed.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Directory settings
     *
     * @return array The keys of DEFAULTS
     */
    public static function of( array $settings ) {
        return self::sanitize( $settings ) + self::DEFAULTS;
    }

    /**
     * The valid colour settings of an input; keys that are missing or not valid are left out.
     *
     * @since WPUF_SINCE
     *
     * @param array $input Settings
     *
     * @return array
     */
    public static function sanitize( array $input ) {
        $out = [];

        foreach ( array_intersect_key( $input, self::DEFAULTS ) as $key => $value ) {
            $valid = is_string( $value ) && ( 'color_source' === $key ? in_array( $value, self::SOURCES, true ) : null !== sanitize_hex_color( $value ) );

            if ( $valid ) {
                $out[ $key ] = $value;
            }
        }

        return $out;
    }
}
