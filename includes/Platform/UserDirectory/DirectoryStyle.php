<?php
/**
 * User directory style settings
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\UserDirectory;

/**
 * The colours of a directory and its profiles, with the choices of Settings >
 * Appearance: the plugin's own (black), the theme's, or picked ones. Never
 * saved: the plugin's own. With them the corners, and the cover of a profile whose
 * member has no cover photo. Frontend\Directory\Mount_Style turns all of it into CSS.
 *
 * @since WPUF_SINCE
 */
class DirectoryStyle {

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
        'corner_style'       => 'soft',
        'cover_style'        => 'plain',
        'cover_image'        => 0,
    ];

    /**
     * The settings with a fixed list of values.
     */
    const CHOICES = [
        'color_source' => [ 'default', 'theme', 'custom' ],
        'corner_style' => [ 'square', 'soft', 'round' ],
        'cover_style'  => [ 'plain', 'color', 'image' ],
    ];

    /**
     * The style of a directory, complete and typed.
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
     * The valid style settings of an input; keys that are missing or not valid are left out.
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
            if ( 'cover_image' === $key ) {
                // An attachment id; whether it is an image shows when its URL is asked for.
                if ( is_numeric( $value ) && $value >= 0 ) {
                    $out[ $key ] = (int) $value;
                }
            } elseif ( is_string( $value ) && ( isset( self::CHOICES[ $key ] ) ? in_array( $value, self::CHOICES[ $key ], true ) : null !== sanitize_hex_color( $value ) ) ) {
                $out[ $key ] = $value;
            }
        }

        return $out;
    }
}
