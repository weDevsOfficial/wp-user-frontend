<?php
/**
 * The colours of a user directory as CSS
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend\Directory;

use WeDevs\Wpuf\Frontend\Appearance;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryColors;

/**
 * The style attribute of a directory's mount: the kit's colour variables, and
 * the directory's own (`--wpuf-ud-own-*`, read by user-directory.css for the list
 * and the profile alike). On the mount, so two directories on a page can differ. No hooks.
 *
 * @since WPUF_SINCE
 */
class Color_Style {

    /**
     * Kit variable => the directory's.
     */
    const OWN = [
        '--wpuf-fe-text'    => '--wpuf-ud-own-text',
        '--wpuf-fe-muted'   => '--wpuf-ud-own-muted',
        '--wpuf-fe-border'  => '--wpuf-ud-own-border',
        '--wpuf-fe-surface' => '--wpuf-ud-own-surface',
    ];

    /**
     * @var Appearance
     */
    private $appearance;

    /**
     * @since WPUF_SINCE
     *
     * @param Appearance $appearance Resolves a colour source
     */
    public function __construct( Appearance $appearance ) {
        $this->appearance = $appearance;
    }

    /**
     * The CSS declarations of a directory's colours, empty for the plugin's own.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Directory settings
     *
     * @return string
     */
    public function of( array $settings ) {
        $colors = DirectoryColors::of( $settings );
        $vars   = $this->appearance->palette( $colors['color_source'], $colors );

        foreach ( array_intersect_key( self::OWN, $vars ) as $kit => $own ) {
            $vars[ $own ] = $vars[ $kit ];
        }

        // The kit's quietest text (icons of empty lists) has no setting of its own.
        if ( isset( $vars['--wpuf-fe-muted'] ) ) {
            $vars['--wpuf-fe-faint'] = $vars['--wpuf-fe-muted'];
        }

        // Quiet fills (table head, hover, placeholders) follow the text and the background.
        if ( isset( $vars['--wpuf-fe-text'] ) || isset( $vars['--wpuf-fe-surface'] ) ) {
            $mix = 'color-mix(in srgb, ' . ( $vars['--wpuf-fe-text'] ?? '#111827' ) . ' %d%%, ' . ( $vars['--wpuf-fe-surface'] ?? '#ffffff' ) . ')';

            $vars['--wpuf-fe-soft']     = sprintf( $mix, 3 );
            $vars['--wpuf-fe-hover']    = sprintf( $mix, 6 );
            $vars['--wpuf-ud-own-soft'] = sprintf( $mix, 3 );
            $vars['--wpuf-ud-own-fill'] = sprintf( $mix, 12 );
        }

        return Appearance::declarations( $vars );
    }
}
