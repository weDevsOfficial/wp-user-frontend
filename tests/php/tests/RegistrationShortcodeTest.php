<?php
/**
 * The [wpuf-registration] shortcode: its role attribute is honoured only on a
 * post written by a user who may promote users (or in a theme template);
 * anyone else's post registers visitors with the site's default role.
 *
 * @package WP_User_Frontend
 */

class RegistrationShortcodeTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        update_option( 'users_can_register', 1 );
        update_option( 'default_role', 'subscriber' );
        update_option(
            'wpuf_profile',
            [
                'reg_override_page'      => self::factory()->post->create( [ 'post_type' => 'page' ] ),
                'register_link_override' => 'on',
            ]
        );
    }

    public function tear_down() {
        $_POST = [];
        unset( $GLOBALS['post'] );
        parent::tear_down();
    }

    /**
     * A visitor registers through `[wpuf-registration role="contributor"]`
     * shown on a page by the given author (none: a theme template).
     *
     * @param int $page_author Author of the page holding the shortcode, 0 for none
     *
     * @return string[] The new user's roles
     */
    private function register_on_a_page_by( $page_author ) {
        $GLOBALS['post'] = $page_author ? get_post( self::factory()->post->create( [ 'post_type' => 'page', 'post_author' => $page_author ] ) ) : null;
        wp_set_current_user( 0 );

        $html = do_shortcode( '[wpuf-registration role="contributor"]' );
        $this->assertMatchesRegularExpression( '/name="urhidden" value="([^"]*)"/', $html );
        preg_match( '/name="urhidden" value="([^"]*)"/', $html, $role );
        preg_match( '/name="user_nonce" value="([^"]*)"/', $html, $nonce );

        $login = 'visitor' . wp_rand();
        $_POST = [
            'wpuf_registration' => 'true',
            '_wpnonce'          => wp_create_nonce( 'wpuf_registration_action' ),
            'reg_fname'         => 'New',
            'reg_lname'         => 'Visitor',
            'reg_email'         => $login . '@example.com',
            'log'               => $login,
            'pwd1'              => 'Passw0rd!x',
            'pwd2'              => 'Passw0rd!x',
            'urhidden'          => html_entity_decode( $role[1] ),
            'user_nonce'        => html_entity_decode( $nonce[1] ),
        ];

        // The registration ends with a redirect and exit: stop there with the new user's id.
        add_filter(
            'wpuf_registration_redirect',
            function ( $redirect, $user_id ) {
                throw new RuntimeException( absint( $user_id ) );
            },
            10,
            2
        );

        try {
            wpuf()->frontend->registration->process_registration();
            $this->fail( 'Registration did not finish.' );
        } catch ( RuntimeException $e ) {
            return get_userdata( (int) $e->getMessage() )->roles;
        }
    }

    public function test_a_page_by_an_author_who_cannot_promote_users_registers_the_default_role() {
        $author = self::factory()->user->create( [ 'role' => 'author' ] );

        $this->assertSame( [ 'subscriber' ], $this->register_on_a_page_by( $author ) );
    }

    public function test_a_page_by_an_admin_or_a_theme_template_registers_the_shortcodes_role() {
        $admin = self::factory()->user->create( [ 'role' => 'administrator' ] );

        $this->assertSame( [ 'contributor' ], $this->register_on_a_page_by( $admin ), 'page by an admin' );
        $this->assertSame( [ 'contributor' ], $this->register_on_a_page_by( 0 ), 'theme template' );
    }
}
