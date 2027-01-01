<?php
/**
 * PayPal: what the site sends when a buyer goes to PayPal. Amounts of
 * currencies PayPal takes in whole units only (JPY, HUF, TWD) carry no
 * decimals, and a recurring pack with a billing limit ("for N installments")
 * creates a PayPal plan that bills exactly that many times.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Lib\Gateway\Paypal;

/**
 * Thrown by the test's wp_redirect filter to stop at the approval redirect
 * (an Error, so the gateway's catch of \Exception lets it through).
 */
class Wpuf_Test_Paypal_Redirected extends \Error {}

class PaypalOrderAmountsTest extends WP_UnitTestCase {

    /** Requests sent to PayPal: [ url, decoded body ]. */
    private $sent = [];

    public function set_up() {
        parent::set_up();

        $this->sent = [];
        add_filter( 'pre_http_request', [ $this, 'fake_paypal' ], 10, 3 );
        add_filter(
            'wp_redirect', function () {
                throw new Wpuf_Test_Paypal_Redirected( 'redirected to PayPal' );
            }
        );
        update_option( 'wpuf_payment', [ 'paypal_client_id' => 'id', 'paypal_client_secret' => 'secret', 'paypal_test_mode' => 'on' ] );
    }

    public function tear_down() {
        remove_filter( 'pre_http_request', [ $this, 'fake_paypal' ], 10 );
        remove_all_filters( 'wp_redirect' );
        parent::tear_down();
    }

    public function fake_paypal( $pre, $args, $url ) {
        $this->sent[] = [ $url, isset( $args['body'] ) && is_string( $args['body'] ) ? json_decode( $args['body'], true ) : null ];

        // A test's own earlier answer for this request wins.
        if ( false !== $pre ) {
            return $pre;
        }

        $approve = [ [ 'rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/approve' ], [ 'rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/approve' ] ];

        if ( false !== strpos( $url, '/oauth2/token' ) ) {
            $body = [ 'access_token' => 'tok' ];
        } elseif ( false !== strpos( $url, '/catalogs/products' ) ) {
            $body = [ 'id' => 'PROD-1' ];
        } elseif ( false !== strpos( $url, '/billing/plans' ) ) {
            $body = [ 'id' => 'P-1', 'status' => 'ACTIVE' ];
        } elseif ( false !== strpos( $url, '/billing/subscriptions' ) ) {
            $body = [ 'id' => 'I-1', 'status' => 'APPROVAL_PENDING', 'links' => $approve ];
        } else {
            $body = [ 'id' => 'ORDER1', 'status' => 'CREATED', 'links' => $approve ];
        }

        return [ 'headers' => [], 'body' => wp_json_encode( $body ), 'response' => [ 'code' => 201, 'message' => 'Created' ], 'cookies' => [], 'filename' => null ];
    }

    /** The decoded body of the first request sent to a URL part. */
    private function sent_to( $part ) {
        foreach ( $this->sent as $request ) {
            if ( false !== strpos( $request[0], $part ) && is_array( $request[1] ) ) {
                return $request[1];
            }
        }

        return null;
    }

    /** Send a buyer to PayPal for a pack, as the pay page does. */
    private function pay( $pack_id, $price, $currency, array $custom = [] ) {
        $buyer = self::factory()->user->create();
        wp_set_current_user( $buyer );

        try {
            ( new Paypal() )->prepare_to_send(
                [
                    'user_info'   => [ 'id' => $buyer, 'email' => 'buyer@example.test', 'first_name' => 'B', 'last_name' => 'Uyer' ],
                    'type'        => 'pack',
                    'item_number' => $pack_id,
                    'item_name'   => get_the_title( $pack_id ),
                    'price'       => $price,
                    'currency'    => $currency,
                    'custom'      => $custom,
                ]
            );
        } catch ( Wpuf_Test_Paypal_Redirected $redirected ) {
            return true;
        }

        return false;
    }

    private function pack( array $meta ) {
        $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish', 'post_title' => 'Gold' ] );

        foreach ( $meta as $key => $value ) {
            update_post_meta( $pack, $key, $value );
        }

        return $pack;
    }

    /**
     * A one-time pack priced in yen is sent to PayPal in whole yen (PayPal
     * refuses decimals for JPY), while a dollar price keeps its cents.
     */
    public function test_a_yen_order_is_sent_in_whole_yen() {
        $pack = $this->pack( [ '_billing_amount' => '1000.40' ] );

        $this->assertTrue( $this->pay( $pack, 1000.40, 'JPY' ) );
        $order = $this->sent_to( '/checkout/orders' );
        $this->assertSame( '1000', $order['purchase_units'][0]['amount']['value'] );

        $this->sent = [];
        $this->assertTrue( $this->pay( $pack, 1000.40, 'USD' ) );
        $this->assertSame( '1000.40', $this->sent_to( '/checkout/orders' )['purchase_units'][0]['amount']['value'] );
    }

    /**
     * A recurring pack "for 6 installments" creates a PayPal plan that bills
     * 6 times; without a limit the plan bills until it is cancelled.
     */
    public function test_a_billing_limit_creates_a_plan_with_that_many_payments() {
        $recurring = [ 'recurring_pay' => 'yes' ];
        $limited   = $this->pack( [ '_billing_amount' => '20', '_recurring_pay' => 'yes', '_cycle_period' => 'month', '_billing_cycle_number' => '1', '_enable_billing_limit' => 'yes', '_billing_limit' => '6' ] );

        $this->assertTrue( $this->pay( $limited, 20, 'USD', $recurring ) );
        $plan    = $this->sent_to( '/billing/plans' );
        $regular = wp_list_filter( $plan['billing_cycles'], [ 'tenure_type' => 'REGULAR' ] );
        $this->assertSame( 6, array_values( $regular )[0]['total_cycles'] );

        $this->sent = [];
        $open       = $this->pack( [ '_billing_amount' => '20', '_recurring_pay' => 'yes', '_cycle_period' => 'month', '_billing_cycle_number' => '1' ] );

        $this->assertTrue( $this->pay( $open, 20, 'USD', $recurring ) );
        $regular = wp_list_filter( $this->sent_to( '/billing/plans' )['billing_cycles'], [ 'tenure_type' => 'REGULAR' ] );
        $this->assertSame( 0, array_values( $regular )[0]['total_cycles'] );
    }

    /**
     * A one-time order sends the buyer settings where Orders v2 reads them
     * now (payment_source.paypal.experience_context, not the deprecated
     * application_context), and the buyer goes to the "payer-action" link
     * PayPal returns for such orders.
     */
    public function test_an_order_uses_the_current_paypal_buyer_settings() {
        $pack = $this->pack( [ '_billing_amount' => '15' ] );
        $to   = '';
        remove_all_filters( 'wp_redirect' );
        add_filter(
            'wp_redirect', function ( $location ) use ( &$to ) {
                $to = $location;
                throw new Wpuf_Test_Paypal_Redirected( 'redirected to PayPal' );
            }
        );
        add_filter(
            'pre_http_request', function ( $pre, $args, $url ) {
                if ( false === strpos( $url, '/checkout/orders' ) ) {
                    return $pre;
                }
                $body = [ 'id' => 'ORDER2', 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [ [ 'rel' => 'self', 'href' => 'https://api-m.sandbox.paypal.com/v2/checkout/orders/ORDER2' ], [ 'rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER2' ] ] ];

                return [ 'headers' => [], 'body' => wp_json_encode( $body ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => null ];
            }, 5, 3
        );

        $this->assertTrue( $this->pay( $pack, 15, 'USD' ) );
        $order = $this->sent_to( '/checkout/orders' );

        $this->assertArrayNotHasKey( 'application_context', $order );
        $experience = $order['payment_source']['paypal']['experience_context'];
        $this->assertSame( 'PAY_NOW', $experience['user_action'] );
        $this->assertSame( 'NO_SHIPPING', $experience['shipping_preference'] );
        $this->assertNotEmpty( $experience['return_url'] );
        $this->assertNotEmpty( $experience['cancel_url'] );
        $this->assertSame( 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER2', $to );
    }

    /**
     * A site snippet written for the old order shape (it sets
     * application_context through wpuf_paypal_order_data) keeps working: its
     * values reach PayPal in experience_context, and only one object is sent.
     */
    public function test_an_old_order_data_filter_still_applies() {
        $pack = $this->pack( [ '_billing_amount' => '15' ] );
        add_filter(
            'wpuf_paypal_order_data', function ( $order ) {
                $order['application_context'] = [ 'brand_name' => 'Old Snippet Brand', 'locale' => 'en-GB' ];

                return $order;
            }
        );

        $this->assertTrue( $this->pay( $pack, 15, 'USD' ) );
        $order = $this->sent_to( '/checkout/orders' );

        $this->assertArrayNotHasKey( 'application_context', $order );
        $experience = $order['payment_source']['paypal']['experience_context'];
        $this->assertSame( 'Old Snippet Brand', $experience['brand_name'] );
        $this->assertSame( 'en-GB', $experience['locale'] );
        $this->assertSame( 'PAY_NOW', $experience['user_action'], 'our own settings stay' );
    }
}
