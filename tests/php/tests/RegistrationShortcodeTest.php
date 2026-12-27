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
     * @param int    $page_author  Author of the page holding the shortcode, 0 for none
     * @param string $page_content The page's saved content
     *
     * @return string[] The new user's roles
     */
    private function register_on_a_page_by( $page_author, $page_content = '[wpuf-registration role="contributor"]' ) {
        $GLOBALS['post'] = $page_author ? get_post( self::factory()->post->create( [ 'post_type' => 'page', 'post_author' => $page_author, 'post_content' => $page_content ] ) ) : null;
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

    /**
     * Text printed into an admin's page from elsewhere (a comment excerpt in a Latest Comments
     * block) runs through the page's shortcodes too: its role is not the page author's (wpuf-pro#2079).
     */
    public function test_a_shortcode_the_page_itself_does_not_hold_registers_the_default_role() {
        $admin = self::factory()->user->create( [ 'role' => 'administrator' ] );

        $this->assertSame( [ 'subscriber' ], $this->register_on_a_page_by( $admin, '<!-- wp:latest-comments /-->' ) );
        $this->assertSame( [ 'subscriber' ], $this->register_on_a_page_by( $admin, '[wpuf-registration role="editor"]' ), 'another role in the page' );
    }

    /**
     * A comment's text and excerpt never carry a working [wpuf-registration] (wpuf-pro#2079).
     */
    public function test_comment_text_and_excerpts_escape_the_registration_shortcode() {
        $post    = self::factory()->post->create();
        $comment = self::factory()->comment->create( [ 'comment_post_ID' => $post, 'comment_content' => 'Hi [wpuf-registration role=editor]', 'comment_approved' => 1 ] );

        $this->assertStringNotContainsString( '[wpuf-registration', get_comment_excerpt( $comment ) );
        $this->assertStringNotContainsString( 'urhidden', do_shortcode( get_comment_excerpt( $comment ) ) );
        $this->assertStringNotContainsString( '[wpuf-registration', apply_filters( 'comment_text', get_comment_text( $comment ), get_comment( $comment ), [] ) );
    }

    /**
     * On a page without a post (a 404, an empty search) a widget prints a visitor's text, such as a
     * comment author's name: a [wpuf-registration] in it registers the default role.
     */
    public function test_a_widget_on_a_page_without_a_post_registers_the_default_role() {
        $role = null;
        add_filter(
            'wpuf_registration_shortcode_role',
            function ( $given ) use ( &$role ) {
                $role = $given;

                return $given;
            }
        );
        $GLOBALS['post'] = null;

        apply_filters( 'widget_block_content', '<input value="x"> [wpuf-registration role="editor"]', [], null );

        $this->assertSame( '', $role );
    }

    public function test_a_comment_authors_name_escapes_the_registration_shortcode() {
        $comment = self::factory()->comment->create( [ 'comment_post_ID' => self::factory()->post->create(), 'comment_author' => '[wpuf-registration role=editor]', 'comment_approved' => 1 ] );

        $this->assertStringNotContainsString( '[wpuf-registration', get_comment_author( $comment ) );
    }
}
