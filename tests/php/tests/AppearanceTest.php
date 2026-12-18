<?php
/**
 * Settings > Appearance (Frontend\Appearance): the colours of the account page,
 * plans, checkout and dashboard; nothing for the default source, the picked
 * colours for custom, the theme's for theme, never forms, the login screens or
 * the User Directory, and only plain colours are printed.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Appearance;

class AppearanceTest extends WP_UnitTestCase {

    public function tear_down() {
        delete_option( Appearance::OPTION );
        parent::tear_down();
    }

    public function test_the_default_source_prints_nothing() {
        $this->assertSame( '', ( new Appearance() )->css() );

        update_option( Appearance::OPTION, [ 'color_source' => 'default', 'primary_color' => '#ff0000' ] );

        $this->assertSame( '', ( new Appearance() )->css(), 'Saved custom colours stay off until Custom is chosen.' );
    }

    public function test_custom_colours_are_scoped_to_the_apps_and_drive_the_states() {
        update_option(
            Appearance::OPTION,
            [
                'color_source'       => 'custom',
                'primary_color'      => '#2563eb',
                'primary_text_color' => '#ffffff',
                'border_color'       => '',
            ]
        );

        $css = ( new Appearance() )->css();

        foreach ( Appearance::APPS as $app ) {
            $this->assertStringContainsString( '.wpuf-frontend[data-wpuf-mount="' . $app . '"]', $css );
        }

        $this->assertStringNotContainsString( 'data-wpuf-mount="forms"', $css );
        $this->assertStringNotContainsString( 'data-wpuf-mount="login"', $css );
        $this->assertStringNotContainsString( 'data-wpuf-mount="user-directory"', $css );
        $this->assertStringContainsString( '--wpuf-fe-primary:#2563eb;', $css );
        $this->assertStringContainsString( '--wpuf-fe-primary-text:#ffffff;', $css );
        $this->assertStringContainsString( '--wpuf-fe-primary-hover:', $css );
        $this->assertStringNotContainsString( '--wpuf-fe-border', $css, 'An empty colour keeps the kit default.' );
    }

    public function test_invalid_custom_values_are_dropped() {
        update_option(
            Appearance::OPTION,
            [
                'color_source'  => 'custom',
                'primary_color' => 'red;}body{display:none',
                'text_color'    => 'url(https://example.com/x)',
            ]
        );

        $this->assertSame( '', ( new Appearance() )->css() );
    }

    public function test_the_theme_source_prints_only_plain_colours() {
        update_option( Appearance::OPTION, [ 'color_source' => 'theme' ] );

        $vars = ( new Appearance() )->variables();

        foreach ( $vars as $name => $value ) {
            $this->assertStringStartsWith( '--wpuf-fe-', $name );
            $this->assertTrue( Appearance::is_color( $value ), $value );
        }
    }

    public function test_a_filter_can_not_print_anything_but_colours() {
        update_option( Appearance::OPTION, [ 'color_source' => 'custom', 'primary_color' => '#111111' ] );

        $filter = function ( $vars ) {
            $vars['--wpuf-fe-text'] = 'expression(alert(1))';
            $vars['color']          = '#000000';

            return $vars;
        };

        add_filter( 'wpuf_frontend_color_variables', $filter );
        $vars = ( new Appearance() )->variables();
        remove_filter( 'wpuf_frontend_color_variables', $filter );

        $this->assertSame( [ '--wpuf-fe-primary' => '#111111' ], $vars );
    }

    public function test_is_color() {
        foreach ( [ '#fff', '#2563EB', 'var(--wp--preset--color--primary)', 'rgb(1, 2, 3)', 'color-mix(in srgb, #111 62%, #fff)' ] as $ok ) {
            $this->assertTrue( Appearance::is_color( $ok ), $ok );
        }

        foreach ( [ 'red;}', 'url(x)', 'var(--evil)', 'linear-gradient(#fff,#000)', '', null, [] ] as $bad ) {
            $this->assertFalse( Appearance::is_color( $bad ), wp_json_encode( $bad ) );
        }
    }

    public function test_the_colour_source_is_sanitized() {
        $this->assertSame( 'theme', wpuf_sanitize_color_source( 'theme' ) );
        $this->assertSame( 'default', wpuf_sanitize_color_source( 'neon' ) );
        $this->assertSame( 'default', wpuf_sanitize_color_source( [ 'custom' ] ) );
    }
}
