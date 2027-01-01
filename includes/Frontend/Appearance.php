<?php

namespace WeDevs\Wpuf\Frontend;

use WeDevs\Wpuf\Platform\Stores\Stores;

/**
 * The colours of the frontend apps (Settings > Appearance): the account page,
 * the plans, the checkout and the dashboard. Post forms, registration forms and
 * the login screens keep the looks of their own templates and layouts, and a
 * User Directory has the same choices in its own settings (Directory\Mount_Style),
 * so they are left out.
 *
 * Three sources (`wpuf_appearance[color_source]`):
 * - `default`: the kit's own colours (kit.css), nothing is printed;
 * - `theme`: the active theme's colours from its theme.json global styles
 *   (button, link, text and background), so the apps follow the theme;
 * - `custom`: the colours picked in the settings.
 *
 * The result is a block of `--wpuf-fe-*` variables added to the runtime
 * stylesheet, scoped to the mounts of those apps.
 *
 * @since WPUF_SINCE
 */
class Appearance {

    /**
     * Option key.
     */
    const OPTION = 'wpuf_appearance';

    /**
     * The apps the colours apply to (Renderer mount names).
     */
    const APPS = [ 'account', 'plans', 'checkout', 'dashboard' ];

    /**
     * Setting name => kit variable, for the custom colours.
     */
    const CUSTOM = [
        'primary_color'      => '--wpuf-fe-primary',
        'primary_text_color' => '--wpuf-fe-primary-text',
        'text_color'         => '--wpuf-fe-text',
        'muted_color'        => '--wpuf-fe-muted',
        'border_color'       => '--wpuf-fe-border',
        'background_color'   => '--wpuf-fe-surface',
    ];

    /**
     * The variables for the chosen source (variable => CSS colour), empty for the default.
     *
     * @since WPUF_SINCE
     *
     * @return array
     */
    public function variables() {
        $source = Stores::settings()->get( self::OPTION, 'color_source', 'default' );
        $colors = [];

        foreach ( array_keys( self::CUSTOM ) as $setting ) {
            $colors[ $setting ] = Stores::settings()->get( self::OPTION, $setting, '' );
        }

        $vars = $this->palette( $source, $colors );

        /**
         * Filters the colour variables of the frontend apps (Settings > Appearance).
         *
         * @since WPUF_SINCE
         *
         * @param array  $vars   Variable (`--wpuf-fe-primary`, ...) => CSS colour
         * @param string $source default | theme | custom
         */
        $vars = (array) apply_filters( 'wpuf_frontend_color_variables', $vars, $source );

        return self::plain( $vars );
    }

    /**
     * The variables of a colour source, empty for the default.
     *
     * @since WPUF_SINCE
     *
     * @param string $source default | theme | custom
     * @param array  $colors Picked colours by setting name (CUSTOM), for custom
     *
     * @return array Variable => CSS colour
     */
    public function palette( $source, array $colors = [] ) {
        if ( 'custom' === $source ) {
            return self::plain( $this->custom( $colors ) );
        }

        return 'theme' === $source ? self::plain( $this->theme() ) : [];
    }

    /**
     * Only kit variables with a plain colour.
     *
     * @param array $vars Variable => value
     *
     * @return array
     */
    private static function plain( array $vars ) {
        return array_filter(
            $vars,
            function ( $value, $name ) {
                return 0 === strpos( (string) $name, '--wpuf-fe-' ) && self::is_color( $value );
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * The CSS block for the runtime stylesheet, empty when nothing changes.
     *
     * @since WPUF_SINCE
     *
     * @return string
     */
    public function css() {
        $vars = $this->variables();

        if ( ! $vars ) {
            return '';
        }

        $selectors = array_map(
            function ( $app ) {
                return '.wpuf-frontend[data-wpuf-mount="' . $app . '"]';
            },
            self::APPS
        );

        return implode( ',', $selectors ) . '{' . self::declarations( $vars ) . '}';
    }

    /**
     * Variables as CSS declarations, with the states the kit derives from the primary colour.
     *
     * @since WPUF_SINCE
     *
     * @param array $vars Variable => CSS colour, checked (palette(), variables())
     *
     * @return string
     */
    public static function declarations( array $vars ) {
        if ( isset( $vars['--wpuf-fe-primary'] ) ) {
            $vars['--wpuf-fe-primary-hover'] = 'color-mix(in srgb, var(--wpuf-fe-primary) 88%, #000)';
            $vars['--wpuf-fe-focus']         = '0 0 0 3px color-mix(in srgb, var(--wpuf-fe-primary) 22%, transparent)';
        }

        $css = '';

        foreach ( $vars as $name => $value ) {
            $css .= $name . ':' . $value . ';';
        }

        return $css;
    }

    /**
     * The custom colours that are set.
     *
     * @param array $colors Picked colours by setting name
     *
     * @return array
     */
    private function custom( array $colors ) {
        $vars = [];

        foreach ( self::CUSTOM as $setting => $var ) {
            $color = sanitize_hex_color( (string) ( $colors[ $setting ] ?? '' ) );

            if ( $color ) {
                $vars[ $var ] = $color;
            }
        }

        return $vars;
    }

    /**
     * The theme's colours (theme.json global styles). A block theme sets them; a
     * classic theme without theme.json gets WordPress's own defaults (dark buttons).
     *
     * @return array
     */
    private function theme() {
        if ( ! function_exists( 'wp_get_global_styles' ) ) {
            return [];
        }

        $styles = wp_get_global_styles( [], [ 'transforms' => [ 'resolve-variables' ] ] );
        $pick   = function ( array $path ) use ( $styles ) {
            $value = $styles;

            foreach ( $path as $key ) {
                if ( ! is_array( $value ) || ! isset( $value[ $key ] ) ) {
                    return '';
                }

                $value = $value[ $key ];
            }

            return is_string( $value ) && self::is_color( $value ) ? trim( $value ) : '';
        };

        $primary    = $pick( [ 'elements', 'button', 'color', 'background' ] );
        $primary    = $primary ? $primary : $pick( [ 'elements', 'link', 'color', 'text' ] );
        $on_primary = $pick( [ 'elements', 'button', 'color', 'text' ] );
        $text       = $pick( [ 'color', 'text' ] );
        $background = $pick( [ 'color', 'background' ] );
        $vars       = [];

        if ( $primary ) {
            $vars['--wpuf-fe-primary'] = $primary;
        }

        if ( $on_primary ) {
            $vars['--wpuf-fe-primary-text'] = $on_primary;
        }

        if ( $text ) {
            $vars['--wpuf-fe-text'] = $text;
        }

        if ( $background ) {
            $vars['--wpuf-fe-surface'] = $background;
        }

        // Secondary text and borders: the theme's text mixed into its background.
        if ( $text && $background ) {
            $vars['--wpuf-fe-muted']  = 'color-mix(in srgb, ' . $text . ' 62%, ' . $background . ')';
            $vars['--wpuf-fe-border'] = 'color-mix(in srgb, ' . $text . ' 14%, ' . $background . ')';
        }

        return $vars;
    }

    /**
     * Whether a value is a plain CSS colour this class may print: a hex colour,
     * a theme preset variable, rgb()/hsl() with numbers only, or color-mix() of those.
     *
     * @since WPUF_SINCE
     *
     * @param mixed $value Value
     *
     * @return bool
     */
    public static function is_color( $value ) {
        if ( ! is_string( $value ) ) {
            return false;
        }

        $value = trim( $value );
        $color = '#[0-9a-fA-F]{3,8}|var\(--wp--preset--color--[a-z0-9-]+\)|var\(--wpuf-fe-[a-z-]+\)|(?:rgb|hsl)a?\([0-9.,%\s\/deg]+\)|transparent';

        if ( preg_match( '/^(?:' . $color . ')$/', $value ) ) {
            return true;
        }

        return (bool) preg_match( '/^color-mix\(in srgb, (?:' . $color . ')(?: [0-9]{1,3}%)?, (?:' . $color . '|#000|#fff)(?: [0-9]{1,3}%)?\)$/', $value );
    }
}
