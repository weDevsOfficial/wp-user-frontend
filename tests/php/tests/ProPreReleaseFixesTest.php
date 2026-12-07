<?php
/**
 * Pro 5.0.0 pre-release fixes (wpuf-pro#1994): a tax rate below 1% and the
 * fallback rate apply, a zero-amount coupon goes through every check, and
 * Stripe keeps the cents. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProPreReleaseFixesTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( 'WP_User_Frontend_Pro' ) ) {
            $this->markTestSkipped( 'Needs wpuf-pro (WPUF_TESTS_WITH_PRO=1).' );
        }
    }

    public function tear_down() {
        delete_option( 'wpuf_tax_rates' );
        delete_option( 'wpuf_payment_tax' );
        parent::tear_down();
    }

    private function taxes() {
        return new class() {
            use \WeDevs\Wpuf\Pro\Traits\TaxableTrait;
        };
    }

    /**
     * wpuf-pro#2016
     */
    public function test_tax_rate_below_one_percent_is_kept() {
        update_option( 'wpuf_payment_tax', [ 'enable_tax' => 'on', 'fallback_tax_rate' => '10' ] );
        update_option(
            'wpuf_tax_rates',
            [
                [ 'country' => 'US', 'state' => 'CA', 'rate' => '0.5' ],
                [ 'country' => 'DE', 'state' => 'country_wide', 'rate' => '0.25' ],
            ]
        );

        $this->assertSame( 0.5, (float) $this->taxes()->wpuf_tax_rate_country_state( 'US', 'CA' ) );
        $this->assertSame( 0.25, (float) $this->taxes()->wpuf_tax_rate_country_state( 'DE', 'BE' ) );
    }

    /**
     * wpuf-pro#2031
     */
    public function test_fallback_rate_applies_without_a_rate_table() {
        update_option( 'wpuf_payment_tax', [ 'enable_tax' => 'on', 'fallback_tax_rate' => '10' ] );
        delete_option( 'wpuf_tax_rates' );

        $this->assertSame( 10.0, (float) $this->taxes()->wpuf_tax_rate_country_state( 'US', 'CA' ) );
    }

    /**
     * wpuf-pro#2018
     */
    public function test_zero_amount_coupon_is_still_checked() {
        $pack   = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        $coupon = self::factory()->post->create( [ 'post_type' => 'wpuf_coupon', 'post_status' => 'publish' ] );

        update_post_meta( $coupon, '_package', [ 'all' ] );
        update_post_meta( $coupon, '_type', 'amount' );
        update_post_meta( $coupon, '_amount', '0' );
        update_post_meta( $coupon, '_end_date', gmdate( 'Y-m-d', strtotime( '-3 days' ) ) );

        $coupons = ( new ReflectionClass( \WeDevs\Wpuf\Pro\Coupons::class ) )->newInstanceWithoutConstructor();

        $this->assertWPError( $coupons->coupon_validation( 10, $coupon, $pack ), 'an expired zero coupon is refused' );

        delete_post_meta( $coupon, '_end_date' );
        $this->assertSame( 10.0, (float) $coupons->coupon_validation( 10, $coupon, $pack ), 'a valid zero coupon keeps the price' );
    }

    /**
     * wpuf-pro#2013, both copies (each loaded under a test-only class name, without booting it)
     */
    public function test_stripe_keeps_the_cents() {
        $pro = dirname( WPUF_TESTS_PLUGIN_DIR ) . '/wpuf-pro';

        foreach ( [ 'WPUF_Gateway_Stripe_Zzfix_New' => '/modules/stripe/includes/stripe.php', 'WPUF_Gateway_Stripe_Zzfix_Classic' => '/includes/Legacy/modules/stripe/includes/stripe.php' ] as $class => $path ) {
            $file = $pro . $path;

            if ( ! class_exists( $class, false ) ) {
                $source = str_replace(
                    [ '__DIR__', 'class WPUF_Gateway_Stripe {', 'new WPUF_Gateway_Stripe();' ],
                    [ var_export( dirname( $file ), true ), 'class ' . $class . ' {', '' ],
                    file_get_contents( $file ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
                );
                eval( '?>' . $source ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- the module under a test-only name.
            }

            $stripe = ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
            $method = new ReflectionMethod( $class, 'handle_decimal' );
            $method->setAccessible( true );

            $this->assertSame( 1999, $method->invoke( $stripe, 'USD', 19.99, true ), $class );
            $this->assertSame( 19.99, $method->invoke( $stripe, 'USD', 1999, false ), $class );
            $this->assertSame( 500, $method->invoke( $stripe, 'JPY', 500, true ), $class );
        }
    }
}
