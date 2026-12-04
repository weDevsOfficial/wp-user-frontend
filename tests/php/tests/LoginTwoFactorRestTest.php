<?php
/**
 * Two-factor sign-in through the React login form's REST routes
 * (`wpuf/v1/login`, `/login/2fa`): the right password of an account with an
 * authenticator app answers the code step instead of a session, a wrong code
 * keeps the step, the right code signs in, an unknown token starts over.
 *
 * @package WP_User_Frontend
 */
class LoginTwoFactorRestTest extends WP_UnitTestCase {

    private $user;

    private $secret;

    public function set_up() {
        parent::set_up();

        $_SERVER['HTTP_ORIGIN'] = home_url();

        $this->user = self::factory()->user->create_and_get( [ 'user_login' => 'rest_2fa_user', 'user_pass' => 'Right-Pass-1' ] );

        update_option( 'wpuf_2fa', [ 'enable_2fa' => 'on', 'active_2fa_methods' => [ 'totp' => 'totp' ] ] );

        $this->secret = ( new \PragmaRX\Google2FA\Google2FA() )->generateSecretKey();
        wpuf()->two_factor->storage->set_method_secret( $this->user->ID, 'totp', $this->secret );

        add_filter( 'wpuf_rate_limit', '__return_zero' );
        wp_set_current_user( 0 );
        do_action( 'rest_api_init' );
    }

    public function tear_down() {
        unset( $_SERVER['HTTP_ORIGIN'] );
        remove_all_filters( 'wpuf_rate_limit' );
        remove_all_filters( 'wpuf_login_errors' );
        delete_option( 'wpuf_2fa' );

        // The controller keeps the pending step per request; tests share one instance.
        foreach ( [ 'pending_token', 'pending_selector_token', 'pending_destination_label' ] as $property ) {
            $reflection = new ReflectionProperty( \WeDevs\Wpuf\TwoFactor\Login_Controller::class, $property );
            $reflection->setAccessible( true );
            $reflection->setValue( wpuf()->two_factor->login, '' );
        }

        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    private function post( $path, array $body ) {
        $request = new WP_REST_Request( 'POST', '/wpuf/v1' . $path );

        $request->set_header( 'content-type', 'application/json' );
        $request->set_body( wp_json_encode( $body ) );

        return rest_do_request( $request );
    }

    private function hidden() {
        return [
            'wpuf_login'       => 'true',
            'wpuf-login-nonce' => wp_create_nonce( 'wpuf_login_action' ),
            'redirect_to'      => home_url( '/after/' ),
        ];
    }

    private function code_step() {
        $response = $this->post( '/login', [ 'log' => 'rest_2fa_user', 'pwd' => 'Right-Pass-1' ] + $this->hidden() );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'code', $response->get_data()['twofa']['step'] );
        $this->assertFalse( is_user_logged_in(), 'no session before the code' );

        return $response->get_data()['twofa']['token'];
    }

    public function test_right_password_answers_the_code_step_then_the_code_signs_in() {
        $token = $this->code_step();

        $wrong = $this->post( '/login/2fa', [ 'wpuf_2fa_token' => $token, 'wpuf_2fa_code' => '000000' ] + $this->hidden() );

        $this->assertSame( 400, $wrong->get_status() );
        $this->assertSame( $token, $wrong->as_error()->get_error_data()['twofa']['token'], 'a wrong code keeps the step' );

        $code  = ( new \PragmaRX\Google2FA\Google2FA() )->getCurrentOtp( $this->secret );
        $right = $this->post( '/login/2fa', [ 'wpuf_2fa_token' => $token, 'wpuf_2fa_code' => $code ] + $this->hidden() );

        $this->assertSame( 200, $right->get_status() );
        $this->assertSame( home_url( '/after/' ), $right->get_data()['redirect'] );
    }

    public function test_unknown_token_starts_over() {
        $response = $this->post( '/login/2fa', [ 'wpuf_2fa_token' => 'nope', 'wpuf_2fa_code' => '123456' ] + $this->hidden() );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( [], $response->as_error()->get_error_data()['twofa'] );
    }

    public function test_bad_nonce_on_the_code_step_is_refused() {
        $token = $this->code_step();
        $body  = [ 'wpuf_2fa_token' => $token, 'wpuf_2fa_code' => '123456' ] + $this->hidden();

        $body['wpuf-login-nonce'] = 'bad';

        $this->assertSame( 400, $this->post( '/login/2fa', $body )->get_status() );
    }
}
