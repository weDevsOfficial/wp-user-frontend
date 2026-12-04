<?php
/**
 * The classic coupon apply (wpuf_coupon_apply) has the REST twin's limit:
 * 20 tries a minute per visitor, then a refusal. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProCouponApplyRateLimitTest extends WP_Ajax_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( '\WeDevs\Wpuf\Pro\Coupons' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        wp_set_current_user( self::factory()->user->create() );
    }

    public function tear_down() {
        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    private function apply() {
        $_POST    = [
            '_ajax_nonce' => wp_create_nonce( 'wpuf_nonce' ),
            'coupon'      => 'NOPE',
            'pack_id'     => 0,
        ];
        $_REQUEST = $_POST;

        $this->_last_response = '';
        ob_start(); // The ajax die handler collects it into _last_response.

        try {
            ( new ReflectionClass( '\WeDevs\Wpuf\Pro\Coupons' ) )->newInstanceWithoutConstructor()->apply_coupon();
        } catch ( WPAjaxDieContinueException $e ) {
            unset( $e );
        }

        return json_decode( $this->_last_response, true );
    }

    public function test_tries_past_the_limit_are_refused() {
        $limited = 'Too many attempts. Please wait a minute and try again.';

        for ( $i = 0; $i < 20; $i++ ) {
            $this->assertNotSame( $limited, $this->apply()['data']['message'] );
        }

        $this->assertSame( $limited, $this->apply()['data']['message'] );
    }
}
