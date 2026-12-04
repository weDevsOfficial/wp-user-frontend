<?php
/**
 * Free fixes from the 5.0.0 deep review (auth / session): account
 * activation, lost password answers, AI field text, the edit grant.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\WPUF_User;

class AuthsecFixesTest extends WP_Ajax_UnitTestCase {

    public function set_up() {
        parent::set_up();
        add_filter( 'send_auth_cookies', '__return_false' );
    }

    public function tear_down() {
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    private function activate( $class ) {
        $user_id = self::factory()->user->create();
        $user    = new WPUF_User( $user_id );

        $user->mark_unverified();
        $user->set_activation_key( 'key' . $user_id );

        $_GET = [
            'wpuf_registration_activation' => 'key' . $user_id,
            'id'                           => (string) $user_id,
        ];

        ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor()->activation_user_registration();

        return $user_id;
    }

    /** The activation link activates the account; it logs in only a browser with no session. */
    public function test_activation_logs_in_only_when_nobody_is_logged_in() {
        foreach ( [ \WeDevs\Wpuf\Free\Simple_Login::class, \WeDevs\Wpuf\Legacy\Frontend\Simple_Login::class ] as $class ) {
            $someone = self::factory()->user->create();
            wp_set_current_user( $someone );

            $activated = $this->activate( $class );

            $this->assertSame( $someone, get_current_user_id(), $class );
            $this->assertTrue( ( new WPUF_User( $activated ) )->is_verified(), $class );

            wp_set_current_user( 0 );

            $activated = $this->activate( $class );

            $this->assertSame( $activated, get_current_user_id(), $class );
        }
    }

    private function classic_lost_password( $login ) {
        $_POST    = [
            'user_login' => $login,
            '_wpnonce'   => wp_create_nonce( 'wpuf_lost_pass' ),
        ];
        $_REQUEST = $_POST;

        $this->_last_response = '';

        try {
            ob_start();
            ( new ReflectionClass( \WeDevs\Wpuf\Legacy\Frontend\Login_Widget::class ) )->newInstanceWithoutConstructor()->ajax_reset_pass();
        } catch ( WPAjaxDieContinueException $e ) {
            unset( $e );
        } catch ( WPAjaxDieStopException $e ) {
            unset( $e );
        }

        return json_decode( $this->_last_response, true );
    }

    /** The classic widget answers the lost password request the same way whether an account matches or not. */
    public function test_classic_lost_password_same_answer() {
        self::factory()->user->create( [ 'user_login' => 'classic_lost', 'user_email' => 'classic_lost@example.org' ] );
        wp_set_current_user( 0 );

        $unknown_email = $this->classic_lost_password( 'nobody@example.org' );
        $unknown_login = $this->classic_lost_password( 'nobody' );
        $known         = $this->classic_lost_password( 'classic_lost' );

        $this->assertTrue( $known['success'] );
        $this->assertSame( $known, $unknown_email );
        $this->assertSame( $known, $unknown_login );
    }

    /** AI field label and help text reach the builder as safe HTML. */
    public function test_ai_field_label_and_help_are_kses_filtered() {
        $form = \WeDevs\Wpuf\AI\Form_Builder::build_form(
            [
                'fields' => [
                    [
                        'template' => 'text_field',
                        'label'    => 'Name<script>alert(1)</script>',
                        'help'     => '<strong>Tip</strong><img src="x" onerror="alert(1)">',
                    ],
                ],
            ]
        );

        $field = $form['wpuf_fields'][0];

        $this->assertStringNotContainsString( '<script', $field['label'] );
        $this->assertStringStartsWith( 'Name', $field['label'] );
        $this->assertStringContainsString( '<strong>Tip</strong>', $field['help'] );
        $this->assertStringNotContainsString( 'onerror', $field['help'] );
    }

    /**
     * The front-end edit grant for post authors stays on pages and wpuf/v1
     * routes, but not on core REST routes. Own process: it defines REST_REQUEST.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_author_edit_grant_skips_core_rest_routes() {
        $author = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $form   = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );
        $post   = self::factory()->post->create( [ 'post_author' => $author, 'post_status' => 'publish' ] );

        update_post_meta( $post, '_wpuf_form_id', $form );
        update_option( 'wpuf_frontend_posting', [ 'edit_page_id' => self::factory()->post->create( [ 'post_type' => 'page' ] ) ] );

        $grant = function ( $class ) use ( $author, $post ) {
            $handler = ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
            $caps    = $handler->map_capabilities_for_post_authors( [], [ 'edit_published_posts' ], [ 'edit_post', $author, $post ], get_userdata( $author ) );

            return ! empty( $caps['edit_published_posts'] );
        };

        $classes = [ \WeDevs\Wpuf\Frontend\Frontend_Form::class, \WeDevs\Wpuf\Legacy\Frontend\Frontend_Form::class ];

        foreach ( $classes as $class ) {
            $this->assertTrue( $grant( $class ), $class . ' on a page' );
        }

        define( 'REST_REQUEST', true );

        foreach ( $classes as $class ) {
            $GLOBALS['wp']->query_vars['rest_route'] = '/wp/v2/posts/' . $post;
            $this->assertFalse( $grant( $class ), $class . ' on /wp/v2' );

            $GLOBALS['wp']->query_vars['rest_route'] = '/wpuf/v1/frontend/posts/' . $post;
            $this->assertTrue( $grant( $class ), $class . ' on /wpuf/v1' );
        }
    }
}
