<?php
/**
 * A coupon is valid on whole days in the site's timezone, its end date
 * included; a new or changed amount must be above 0 and the end date may
 * not be before the start date (a 0 coupon saved before stays editable).
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Platform\Coupons\CouponStore;

class ProCouponValidityTest extends WP_UnitTestCase {

    private $store;

    private $pack;

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( CouponStore::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->store = wpuf()->platform()->get( CouponStore::class );
        $this->pack  = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        update_post_meta( $this->pack, '_billing_amount', '20' );
    }

    public function tear_down() {
        update_option( 'timezone_string', '' );
        parent::tear_down();
    }

    private function coupon( array $values ) {
        return $this->store->save(
            $values + [
                'code'     => 'ZZDAY' . wp_rand(),
                'type'     => 'amount',
                'amount'   => 5,
                'packages' => [ 'all' ],
                'status'   => 'publish',
            ]
        );
    }

    private function discount( $coupon_id ) {
        return ( new \WeDevs\Wpuf\Pro\Coupons() )->coupon_validation( 20, $coupon_id, $this->pack );
    }

    public function test_the_end_date_is_a_valid_day_in_the_site_timezone() {
        // Far from UTC, so "today" in the site differs from the UTC date for part of the day.
        update_option( 'timezone_string', 'Pacific/Kiritimati' );

        $today     = wp_date( 'Y-m-d' );
        $yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
        $tomorrow  = wp_date( 'Y-m-d', time() + DAY_IN_SECONDS );

        $ends_today = $this->coupon( [ 'end_date' => $today ] );
        $this->assertSame( 15.0, (float) $this->discount( $ends_today['id'] ), 'a coupon ending today still works today' );
        $this->assertSame( 'active', $ends_today['state'] );

        $ended = $this->coupon( [ 'end_date' => $yesterday ] );
        $this->assertWPError( $this->discount( $ended['id'] ) );
        $this->assertSame( 'expired', $ended['state'] );

        $starts_today = $this->coupon( [ 'start_date' => $today ] );
        $this->assertSame( 15.0, (float) $this->discount( $starts_today['id'] ), 'a coupon starting today works from the site\'s midnight' );

        $later = $this->coupon( [ 'start_date' => $tomorrow ] );
        $this->assertWPError( $this->discount( $later['id'] ) );
        $this->assertSame( 'scheduled', $later['state'] );
    }

    public function test_bad_amounts_and_dates_are_refused_but_an_old_zero_coupon_stays_editable() {
        $this->assertSame( 'wpuf_coupon_bad_amount', $this->coupon( [ 'amount' => 0 ] )->get_error_code() );
        $this->assertSame( 'wpuf_coupon_bad_amount', $this->coupon( [ 'amount' => -3 ] )->get_error_code() );
        $this->assertSame( 'wpuf_coupon_bad_amount', $this->coupon( [ 'amount' => 'ten' ] )->get_error_code() );
        $this->assertSame( 'wpuf_coupon_bad_dates', $this->coupon( [ 'start_date' => '2030-01-10', 'end_date' => '2030-01-09' ] )->get_error_code() );

        $saved = $this->coupon( [] );
        $this->assertSame( 'wpuf_coupon_bad_amount', $this->store->save( [ 'amount' => 0 ], $saved['id'] )->get_error_code(), 'an amount changed to 0 is refused' );

        // A coupon the classic editor saved with 0.
        update_post_meta( $saved['id'], '_amount', '0' );
        $this->assertNotWPError( $this->store->save( [ 'code' => 'ZZRENAMED' . wp_rand() ], $saved['id'] ), 're-saving an old 0 coupon still works' );
    }
}
