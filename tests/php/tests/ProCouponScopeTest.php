<?php
/**
 * A coupon saved through the store keeps the scope the admin set: an empty
 * or unknown pack list and an address that is not one are refused (the form
 * refuses them too), not widened to every pack or every user. Runs with
 * WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Platform\Coupons\CouponStore;

class ProCouponScopeTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( CouponStore::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
    }

    public function test_empty_packs_and_bad_emails_are_refused() {
        $store = wpuf()->platform()->get( CouponStore::class );
        $pack  = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        $base  = [ 'code' => 'ZZVALID' . wp_rand(), 'type' => 'amount', 'amount' => 5, 'status' => 'publish' ];

        $this->assertSame( 'wpuf_coupon_packages_required', $store->save( $base + [ 'packages' => [] ] )->get_error_code() );
        $this->assertSame( 'wpuf_coupon_packages_required', $store->save( $base + [ 'packages' => [ '999999' ] ] )->get_error_code() );
        $this->assertSame( 'wpuf_coupon_bad_access', $store->save( $base + [ 'packages' => [ 'all' ], 'access' => "nope\nme@example.com" ] )->get_error_code() );

        $saved = $store->save( $base + [ 'packages' => [ (string) $pack ], 'access' => 'me@example.com' ] );

        $this->assertNotWPError( $saved );
        $this->assertSame( [ (string) $pack ], $saved['packages'] );
        $this->assertNotWPError( $store->save( [ 'amount' => 6 ], $saved['id'] ), 'a partial update without packs keeps working' );
    }
}
