<?php
/**
 * Which packs and members a coupon is for, with the values 4.x stored. Runs
 * with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Coupons;
use WeDevs\Wpuf\Pro\Post_View_Control\Frontend as View_Control;

class ProCouponRulesTest extends WP_UnitTestCase {

    private $pack;

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( Coupons::class ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $this->pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        update_post_meta( $this->pack, '_billing_amount', '20' );
    }

    private function apply( $package, $access = '' ) {
        $coupon = self::factory()->post->create( [ 'post_type' => 'wpuf_coupon' ] );
        update_post_meta( $coupon, '_type', 'amount' );
        update_post_meta( $coupon, '_amount', '5' );
        update_post_meta( $coupon, '_access', $access );
        null === $package || update_post_meta( $coupon, '_package', $package );

        return ( new Coupons() )->coupon_validation( 20, $coupon, $this->pack );
    }

    public function test_the_packs_of_a_coupon() {
        $this->assertEquals( 15, $this->apply( 'all' ), '4.x, no pack picked' );
        $this->assertEquals( 15, $this->apply( [ 'all' ] ) );
        $this->assertEquals( 15, $this->apply( [ (string) $this->pack ] ) );
        $this->assertEquals( 15, $this->apply( [ $this->pack ] ) );

        // No crash, and no discount where 4.x gave none.
        foreach ( [ [ '999999' ], '', null, [] ] as $other ) {
            $this->assertWPError( $this->apply( $other ) );
        }
    }

    public function test_the_email_list_ignores_capitals() {
        wp_set_current_user( self::factory()->user->create( [ 'user_email' => 'Bob@Example.com' ] ) );

        $this->assertEquals( 15, $this->apply( [ 'all' ], [ 'bob@example.com' ] ) );
        $this->assertEquals( 15, $this->apply( [ 'all' ], [ ' BOB@example.com ' ] ) );
        $this->assertWPError( $this->apply( [ 'all' ], [ 'ann@example.com' ] ) );
    }

    public function test_view_control_with_a_cancelled_pack() {
        $user = self::factory()->user->create();
        update_user_meta( $user, '_wpuf_subscription_pack', 'Cancel' );

        $has = new ReflectionMethod( View_Control::class, 'user_has_subscription_pack' );
        $has->setAccessible( true );

        $this->assertFalse( $has->invoke( ( new ReflectionClass( View_Control::class ) )->newInstanceWithoutConstructor(), $user, $this->pack ) );
    }
}
