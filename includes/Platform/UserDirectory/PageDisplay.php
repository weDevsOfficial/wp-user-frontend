<?php
/**
 * User directory page display settings
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\UserDirectory;

/**
 * How the page around a directory looks: its width, the site header and
 * footer, and the page title. The one place that knows these settings: the
 * setup screen's save (DirectoryService) and the page (Frontend\Directory\Page_Frame)
 * both read them from here. A directory saved before them keeps its page as it is:
 * the title shows above the list and not above a profile.
 *
 * @since WPUF_SINCE
 */
class PageDisplay {

    /**
     * Stored keys and what a directory without them does.
     */
    const DEFAULTS = [
        'page_width'         => 'theme',
        'page_max_width'     => 1200,
        'page_header'        => true,
        'page_footer'        => true,
        'page_title'         => true,
        'page_profile_title' => false,
    ];

    /**
     * Widths: as the theme has it, the whole window, or one in pixels.
     */
    const WIDTHS = [ 'theme', 'full', 'custom' ];

    const MIN_WIDTH = 600;

    const MAX_WIDTH = 2400;

    /**
     * The page display of a directory, complete and typed.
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
     * The valid page display settings of an input; keys that are missing or not valid are left out.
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
            if ( ! is_scalar( $value ) ) {
                continue;
            }

            if ( 'page_width' === $key ) {
                if ( in_array( $value, self::WIDTHS, true ) ) {
                    $out[ $key ] = $value;
                }
            } elseif ( 'page_max_width' === $key ) {
                if ( is_numeric( $value ) ) {
                    $out[ $key ] = min( self::MAX_WIDTH, max( self::MIN_WIDTH, (int) $value ) );
                }
            } else {
                $out[ $key ] = (bool) rest_sanitize_boolean( $value );
            }
        }

        return $out;
    }
}
