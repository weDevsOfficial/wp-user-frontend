<?php
/**
 * Pro fixes from the 5.0.0 deep review (auth / ownership): the classic
 * registration handler, profile photo ownership. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Legacy\Frontend\Profile_Form as Legacy_Profile_Form;

class ProAuthsecFixesTest extends WP_Ajax_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( Legacy_Profile_Form::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }
    }

    public function tear_down() {
        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    private function classic_register( $form_id ) {
        $_POST    = [
            '_wpnonce'   => wp_create_nonce( 'wpuf_form_add' ),
            'form_id'    => $form_id,
            'user_email' => 'classic' . $form_id . '@example.org',
        ];
        $_REQUEST = $_POST;

        $this->_last_response = '';

        try {
            ob_start();
            ( new Legacy_Profile_Form() )->user_register();
        } catch ( WPAjaxDieContinueException $e ) {
            unset( $e );
        } catch ( WPAjaxDieStopException $e ) {
            unset( $e );
        }

        return json_decode( $this->_last_response, true );
    }

    /** The classic registration handler only takes a published profile form on a site open to registration. */
    public function test_classic_register_needs_published_profile_form_and_open_registration() {
        update_option( 'users_can_register', 1 );

        $post_form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );
        $draft     = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'draft' ] );

        foreach ( [ $post_form, $draft, 0 ] as $form_id ) {
            $answer = $this->classic_register( $form_id );
            $this->assertFalse( $answer['success'] );
            $this->assertSame( 'Your selected form is no longer available.', $answer['data']['error'] );
        }

        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );

        update_option( 'users_can_register', 0 );
        $answer = $this->classic_register( $form );
        $this->assertSame( 'User registration disabled, please contact the admin to enable.', $answer['data']['error'] );

        // Open again: the request passes the gate (and stops later, at the form's own checks).
        update_option( 'users_can_register', 1 );
        $answer = $this->classic_register( $form );
        $this->assertNotSame( 'User registration disabled, please contact the admin to enable.', $answer['data']['error'] ?? '' );
        $this->assertNotSame( 'Your selected form is no longer available.', $answer['data']['error'] ?? '' );
        $this->assertFalse( email_exists( 'classic' . $post_form . '@example.org' ) );
    }
}
