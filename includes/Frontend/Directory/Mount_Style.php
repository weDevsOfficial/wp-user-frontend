<?php
/**
 * The style of a user directory as CSS
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Frontend\Directory;

use WeDevs\Wpuf\Frontend\Appearance;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryStyle;

/**
 * The style attribute of a directory's mount (DirectoryStyle): the kit's variables, and
 * the directory's own (`--wpuf-ud-own-*`, read by user-directory.css for the list
 * and the profile alike). On the mount, so two directories on a page can differ. No hooks.
 *
 * @since WPUF_SINCE
 */
class Mount_Style {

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
     * Corner sizes; soft is the kit's own. `photo` is for photos that are no circle: a round one keeps the shape of
     * its design. `pill` is for labels, tags and round icons.
     */
    const CORNERS = [
        'square' => [
            '--wpuf-fe-radius'        => '0px',
            '--wpuf-fe-radius-lg'     => '0px',
            '--wpuf-fe-radius-xl'     => '0px',
            '--wpuf-ud-own-radius-sm' => '0px',
            '--wpuf-ud-own-photo'     => '0px',
            '--wpuf-ud-own-pill'      => '0px',
        ],
        'round'  => [
            '--wpuf-fe-radius'        => '20px',
            '--wpuf-fe-radius-lg'     => '24px',
            '--wpuf-fe-radius-xl'     => '24px',
            '--wpuf-ud-own-radius-sm' => '12px',
            '--wpuf-ud-own-photo'     => '24px',
        ],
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
     * The CSS declarations of a directory's style, empty for the plugin's own.
     *
     * @since WPUF_SINCE
     *
     * @param array $settings Directory settings
     *
     * @return string
     */
    public function of( array $settings ) {
        $style = DirectoryStyle::of( $settings );
        $vars  = $this->appearance->palette( $style['color_source'], $style );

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

        $cover = $this->cover( $style );

        if ( '' !== $cover ) {
            $vars['--wpuf-ud-own-cover'] = $cover;
        }

        return Appearance::declarations( $vars + ( self::CORNERS[ $style['corner_style'] ] ?? [] ) );
    }

    /**
     * The cover of a profile whose member has no cover photo, as a CSS background; empty for the plain one.
     *
     * @param array $style DirectoryStyle::of()
     *
     * @return string
     */
    private function cover( array $style ) {
        if ( 'color' === $style['cover_style'] ) {
            return 'linear-gradient(120deg, var(--wpuf-fe-primary), color-mix(in srgb, var(--wpuf-fe-primary) 55%, var(--wpuf-fe-surface)))';
        }

        $url = 'image' === $style['cover_style'] && $style['cover_image'] ? wp_get_attachment_image_url( $style['cover_image'], '2048x2048' ) : '';
        // esc_url_raw() leaves no quote, backslash or line break to end the string with.
        $url = $url ? esc_url_raw( $url, [ 'http', 'https' ] ) : '';

        return $url ? 'url("' . $url . '") center / cover no-repeat' : '';
    }
}
