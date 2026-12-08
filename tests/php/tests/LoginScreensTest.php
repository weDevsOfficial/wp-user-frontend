<?php
/**
 * The [wpuf-login] screens (login, lost password, reset password) on the
 * React frontend: the mount with its boot data, the classic template where
 * the call renders classic (Renderer); same post fields. What the page
 * loads: the login app only when the screen renders as an app (no classic
 * form bundle, no Pro jQuery layout script), the classic bundle and Pro's
 * script when the screen renders from its template; the screen routing the
 * asset code shares with login_form(); the logged-in view's boot data.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Free\Simple_Login;
use WeDevs\Wpuf\Frontend\Renderer;

class LoginScreensTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        $page = self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => '[wpuf-login]' ] );
        $opts = (array) get_option( 'wpuf_profile', [] );

        $opts['login_page'] = $page;
        update_option( 'wpuf_profile', $opts );
        wp_set_current_user( 0 );

        // Fresh queues: they persist across tests otherwise.
        $GLOBALS['wp_scripts'] = new WP_Scripts();
        $GLOBALS['wp_styles']  = new WP_Styles();
        wpuf()->assets->register_all_scripts();
        do_action( 'wp_enqueue_scripts' );
        $GLOBALS['wp_scripts']->queue = [];
        $GLOBALS['wp_styles']->queue  = [];
    }

    public function tear_down() {
        remove_all_filters( 'login_message' );
        remove_all_actions( 'wpuf_login_form_bottom' );
        remove_all_actions( 'lostpassword_form' );
        remove_all_actions( 'resetpassword_form' );
        unset( $_GET['action'], $_GET['reset'], $_GET['key'], $_GET['login'], $_REQUEST['key'], $_REQUEST['login'] );
        parent::tear_down();
    }

    /**
     * Render the shortcode the classic way (a call Renderer keeps classic).
     */
    private function classic() {
        return Renderer::with_source(
            'block',
            function () {
                return wpuf()->frontend->simple_login->login_form();
            }
        );
    }

    private function boot( $html ) {
        $this->assertSame( 1, preg_match( '#<script type="application/json" class="wpuf-boot">(.*?)</script>#s', $html, $m ), 'a boot script' );

        return json_decode( $m[1], true );
    }

    public function test_renders_the_mount_with_the_template_data() {
        add_filter( 'login_message', function ( $message ) { return $message . '<p class="qa-msg">Hi</p>'; } );
        add_action( 'wpuf_login_form_bottom', function () { echo '<span class="qa-bottom">bottom</span>'; } );

        $html = wpuf()->frontend->simple_login->login_form();

        $this->assertStringContainsString( 'data-wpuf-mount="login"', $html );
        $this->assertStringNotContainsString( 'name="loginform"', $html, 'no classic form' );

        $data = $this->boot( $html );

        $this->assertNotFalse( wp_verify_nonce( $data['nonce'], 'wpuf_login_action' ), 'the nonce process_login() checks' );
        $this->assertSame( wp_lostpassword_url(), $data['lost_password'] );
        $this->assertStringContainsString( 'qa-msg', $data['message'], 'login_message output' );
        $this->assertStringContainsString( 'qa-bottom', $data['bottom'], 'wpuf_login_form_bottom output' );
        $this->assertSame( 'login', $data['view'] );
        $this->assertSame( 'Log in', $data['texts']['buttonText'] );
        $this->assertTrue( wp_script_is( 'wpuf-frontend-login', 'enqueued' ) );
        $this->assertFalse( wp_script_is( 'wpuf-frontend-form', 'enqueued' ), 'no classic form bundle' );
        $this->assertFalse( wp_script_is( 'wpuf-login-form', 'enqueued' ), 'no Pro jQuery layout script' );
    }

    public function test_classic_render_keeps_the_classic_template() {
        // Through the shortcode: it enqueues the screen's assets.
        $html = Renderer::with_source(
            'block',
            function () {
                return do_shortcode( '[wpuf-login]' );
            }
        );

        $this->assertStringContainsString( 'name="loginform"', $html );
        $this->assertStringNotContainsString( 'data-wpuf-mount="login"', $html );

        foreach ( [ 'name="log"', 'name="pwd"', 'name="rememberme"', 'name="wpuf_login"', 'name="wpuf-login-nonce"', 'name="redirect_to"' ] as $field ) {
            $this->assertStringContainsString( $field, $html );
        }

        $this->assertTrue( wp_script_is( 'wpuf-frontend-form', 'enqueued' ), 'classic screen: classic bundle' );

        if ( class_exists( 'WP_User_Frontend_Pro' ) ) {
            $this->assertTrue( wp_script_is( 'wpuf-login-form', 'enqueued' ), 'classic screen: Pro layout script' );
            $this->assertStringContainsString( 'wpufLoginForm', (string) wp_scripts()->get_data( 'wpuf-login-form', 'data' ) );
        }
    }

    public function test_lost_password_screen_renders_the_mount_with_the_template_data() {
        add_action( 'lostpassword_form', function () { echo '<span class="qa-lost">extra</span>'; } );
        $_GET['action'] = 'lostpassword';

        $html = wpuf()->frontend->simple_login->login_form();

        $this->assertStringContainsString( 'data-wpuf-mount="login"', $html );
        $this->assertStringNotContainsString( 'name="lostpasswordform"', $html, 'no classic form' );

        $data = $this->boot( $html );

        $this->assertSame( 'lostpassword', $data['view'] );
        $this->assertNotFalse( wp_verify_nonce( $data['nonce'], 'wpuf_lost_pass' ), 'the nonce process_reset_password() checks' );
        $this->assertStringContainsString( 'qa-lost', $data['hook'], 'lostpassword_form output' );
        $this->assertStringContainsString( 'Please enter your username or email address', $data['notices'] );
        $this->assertStringNotContainsString( 'action=lostpassword', $data['links'], 'no link to this screen' );
        $this->assertSame( 'Get New Password', $data['texts']['buttonText'] );
        $this->assertTrue( wp_script_is( 'wpuf-frontend-login', 'enqueued' ) );
        $this->assertFalse( wp_script_is( 'wpuf-frontend-form', 'enqueued' ), 'no classic form bundle' );
    }

    public function test_reset_password_screen_renders_the_mount_with_the_key() {
        add_action( 'resetpassword_form', function () { echo '<span class="qa-reset">extra</span>'; } );
        $user              = self::factory()->user->create_and_get();
        $key               = get_password_reset_key( $user );
        $_GET['action']    = 'rp';
        $_GET['key']       = $key;
        $_GET['login']     = $user->user_login;
        $_REQUEST['key']   = $key;
        $_REQUEST['login'] = $user->user_login;

        $data = $this->boot( wpuf()->frontend->simple_login->login_form() );

        $this->assertSame( 'resetpass', $data['view'] );
        $this->assertSame( $key, $data['key'] );
        $this->assertSame( $user->user_login, $data['login'] );
        $this->assertNotFalse( wp_verify_nonce( $data['nonce'], 'wpuf_reset_pass' ) );
        $this->assertStringContainsString( 'qa-reset', $data['hook'], 'resetpassword_form output' );
        $this->assertStringContainsString( 'Enter your new password below.', $data['notices'] );
    }

    public function test_classic_render_keeps_the_classic_lost_and_reset_templates() {
        $_GET['action'] = 'lostpassword';
        $lost           = $this->classic();

        $this->assertStringContainsString( 'name="lostpasswordform"', $lost );
        $this->assertStringContainsString( 'name="user_login"', $lost );

        $user           = self::factory()->user->create_and_get();
        $_GET['action'] = 'rp';
        $_GET['key']    = get_password_reset_key( $user );
        $_GET['login']  = $user->user_login;
        $reset          = $this->classic();

        $this->assertStringContainsString( 'name="resetpasswordform"', $reset );

        foreach ( [ 'name="pass1"', 'name="pass2"', 'name="key"', 'name="login"', 'name="wpuf_reset_password"' ] as $field ) {
            $this->assertStringContainsString( $field, $reset );
        }
    }

    public function test_bad_reset_link_shows_the_lost_password_form_with_the_notice() {
        $_GET['action'] = 'rp';
        $_GET['key']    = 'not-a-key';
        $_GET['login']  = 'nobody';

        $data = $this->boot( wpuf()->frontend->simple_login->login_form() );

        $this->assertSame( 'lostpassword', $data['view'] );
        $this->assertStringContainsString( 'invalid or has expired', $data['notices'] );
    }

    public function test_screen_part_follows_the_login_form_routing() {
        $this->assertSame( 'login', Simple_Login::screen_part() );

        $_GET['action'] = 'lostpassword';
        $this->assertSame( 'lost_password', Simple_Login::screen_part() );

        $_GET['action'] = 'rp';
        $this->assertSame( 'lost_password', Simple_Login::screen_part(), 'no or a bad reset key: the lost password form with the notice' );

        $user          = self::factory()->user->create_and_get();
        $_GET['key']   = get_password_reset_key( $user );
        $_GET['login'] = $user->user_login;
        $this->assertSame( 'reset_password', Simple_Login::screen_part() );

        $_GET['action'] = 'resetpass';
        $this->assertSame( 'reset_password', Simple_Login::screen_part() );

        $_GET['reset'] = 'true';
        $this->assertSame( 'login', Simple_Login::screen_part(), 'after a reset the login form shows again' );

        wp_set_current_user( self::factory()->user->create() );
        $this->assertSame( '', Simple_Login::screen_part(), 'logged in: the logged-in view' );
    }

    public function test_pro_layout_reaches_the_app_in_the_boot_data() {
        if ( ! class_exists( 'WP_User_Frontend_Pro' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        $html = do_shortcode( '[wpuf-login]' );

        $this->assertSame( 1, preg_match( '#<script type="application/json" class="wpuf-boot">(.*?)</script>#s', $html, $m ) );

        $data = json_decode( $m[1], true );

        $this->assertArrayHasKey( 'layout', $data['pro'] );
        $this->assertArrayHasKey( 'buttonText', $data['pro']['texts'] );
    }

    public function test_card_boot_data() {
        $user = self::factory()->user->create_and_get( [ 'display_name' => 'Ada' ] );
        wp_set_current_user( $user->ID );

        $html = wpuf()->platform()->get( Renderer::class )->logged_in_card( $user );

        $this->assertStringContainsString( 'data-wpuf-mount="login"', $html );
        $this->assertStringContainsString( 'wpuf-user-loggedin', $html );

        preg_match( '#<script type="application/json" class="wpuf-boot">(.*?)</script>#s', $html, $match );
        $data = json_decode( $match[1], true );

        $this->assertSame( 'loggedin', $data['view'] );
        $this->assertSame( 'Ada', $data['user']['display_name'] );
        $this->assertStringNotContainsString( '&amp;', $data['logout_url'] );
    }
}
