<?php
/**
 * The classic coupon apply (wpuf_coupon_apply): the REST twin's limit of 20
 * tries a minute per visitor, then a refusal; and a coupon sent with a
 * payment gives its discount only after this buyer applied its code to that
 * item. Runs with WPUF_TESTS_WITH_PRO=1.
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

    private function apply( $code = 'NOPE', $pack_id = 0 ) {
        $_POST    = [
            '_ajax_nonce' => wp_create_nonce( 'wpuf_nonce' ),
            'coupon'      => $code,
            'pack_id'     => $pack_id,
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

    public function test_a_coupon_sent_with_a_payment_counts_only_after_the_buyer_applied_its_code() {
        $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        update_post_meta( $pack, '_billing_amount', 100 );
        $other_pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        update_post_meta( $other_pack, '_billing_amount', 100 );

        $coupon = self::factory()->post->create( [ 'post_type' => 'wpuf_coupon', 'post_status' => 'publish', 'post_title' => 'HALFOFF' ] );
        update_post_meta( $coupon, '_type', 'percent' );
        update_post_meta( $coupon, '_amount', 50 );
        update_post_meta( $coupon, '_package', [ $pack, $other_pack ] );

        $coupons = new \WeDevs\Wpuf\Pro\Coupons();
        $this->assertFalse( is_numeric( $coupons->discount( 100, $coupon, $pack ) ), 'the coupon id alone: full price' );

        $applied = $this->apply( 'HALFOFF', $pack );
        $this->assertTrue( $applied['success'], wp_json_encode( $applied ) );
        $this->assertEquals( 50, $coupons->discount( 100, $coupon, $pack ) );
        $this->assertFalse( is_numeric( $coupons->discount( 100, $coupon, $other_pack ) ), 'applied to another pack' );

        wp_set_current_user( self::factory()->user->create() );
        $this->assertFalse( is_numeric( $coupons->discount( 100, $coupon, $pack ) ), 'another buyer' );
    }
}
