<?php
/**
 * PayPal: a user cancel cancels that buyer's subscription and never
 * deactivates the shared billing plan; a capture is recorded only when it
 * matches the amount the site put on the order (orders without a stored
 * amount are recorded as before); a subscription event from PayPal changes
 * only the pack that subscription pays for.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Lib\Gateway\Paypal;
use WeDevs\Wpuf\Platform\Stores\Stores;

class PaypalCancelAndCaptureTest extends WP_UnitTestCase {

    private $requests = [];

    private $paypal;

    public function set_up() {
        parent::set_up();

        ( new \WeDevs\Wpuf\Installer() )->create_tables();

        $this->requests = [];
        add_filter( 'pre_http_request', [ $this, 'fake_paypal' ], 10, 3 );

        // The gateway only, without its hooks.
        $this->paypal = ( new ReflectionClass( Paypal::class ) )->newInstanceWithoutConstructor();
    }

    public function tear_down() {
        remove_filter( 'pre_http_request', [ $this, 'fake_paypal' ], 10 );

        foreach ( [ 'PAYPAL-TRANSMISSION-ID', 'PAYPAL-TRANSMISSION-TIME', 'PAYPAL-TRANSMISSION-SIG', 'PAYPAL-CERT-URL', 'PAYPAL-AUTH-ALGO' ] as $header ) {
            unset( $_SERVER[ $header ] );
        }

        parent::tear_down();
    }

    public function fake_paypal( $pre, $args, $url ) {
        $this->requests[] = $url;

        if ( false !== strpos( $url, '/oauth2/token' ) ) {
            return [ 'headers' => [], 'body' => wp_json_encode( [ 'access_token' => 'tok' ] ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => null ];
        }

        if ( false !== strpos( $url, '/verify-webhook-signature' ) ) {
            return [ 'headers' => [], 'body' => wp_json_encode( [ 'verification_status' => 'SUCCESS' ] ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => null ];
        }

        return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 204, 'message' => 'No Content' ], 'cookies' => [], 'filename' => null ];
    }

    private function subscriber( $paypal_id ) {
        $user = self::factory()->user->create();
        update_user_meta( $user, '_wpuf_subscription_pack', [ 'pack_id' => 1, 'recurring' => 'yes', 'status' => 'completed' ] );

        if ( $paypal_id ) {
            Stores::user_packs()->set_paypal_subscription_id( $user, $paypal_id );
        }

        return $user;
    }

    public function test_cancel_cancels_the_buyers_subscription_only() {
        $user = $this->subscriber( 'I-ABC123' );

        $this->assertTrue( $this->paypal->cancel_subscription( [ 'user_id' => $user ] ) );

        $this->assertStringEndsWith( '/v1/billing/subscriptions/I-ABC123/cancel', end( $this->requests ) );

        foreach ( $this->requests as $url ) {
            $this->assertStringNotContainsString( '/plans/', $url );
        }

        $this->assertSame( 'cancel', get_user_meta( $user, '_wpuf_paypal_subscription_status', true ) );
    }

    public function test_cancel_without_a_stored_subscription_calls_no_api() {
        $user = $this->subscriber( '' );

        $this->assertTrue( $this->paypal->cancel_subscription( [ 'user_id' => $user ] ) );
        $this->assertSame( [], $this->requests );
    }

    private function capture( $id, $value, $order_id ) {
        $user = self::factory()->user->create();

        $method = new ReflectionMethod( Paypal::class, 'process_payment_capture' );
        $method->setAccessible( true );
        $method->invoke(
            $this->paypal,
            [
                'id'                 => $id,
                'amount'             => [ 'value' => $value, 'currency_code' => 'USD' ],
                'custom_id'          => wp_json_encode( [ 'type' => 'post', 'user_id' => $user, 'item_number' => 0, 'subtotal' => 10, 'tax' => 0 ] ),
                'supplementary_data' => [ 'related_ids' => [ 'order_id' => $order_id ] ],
            ]
        );
    }

    public function test_capture_of_the_order_amount_is_recorded() {
        set_transient( 'wpuf_paypal_order_amount_ORDER1', '10.00', HOUR_IN_SECONDS );

        $this->capture( 'CAP1', '10.00', 'ORDER1' );

        $this->assertNotEmpty( Stores::transactions()->find_by_transaction_id( 'CAP1' ) );
        $this->assertFalse( get_transient( 'wpuf_paypal_order_amount_ORDER1' ) );
    }

    public function test_capture_without_a_stored_amount_is_recorded() {
        $this->capture( 'CAP2', '10.00', 'ORDER2' );

        $this->assertNotEmpty( Stores::transactions()->find_by_transaction_id( 'CAP2' ) );
    }

    public function test_capture_of_another_amount_is_refused() {
        set_transient( 'wpuf_paypal_order_amount_ORDER3', '10.00', HOUR_IN_SECONDS );

        try {
            $this->capture( 'CAP3', '1.00', 'ORDER3' );
            $this->fail( 'expected a refusal' );
        } catch ( \Exception $e ) {
            $this->assertSame( 'Payment amount does not match the order', $e->getMessage() );
        }

        $this->assertEmpty( Stores::transactions()->find_by_transaction_id( 'CAP3' ) );
    }

    /**
     * Deliver a signed webhook event to the gateway, as PayPal posts it.
     *
     * @param string $type    Event type
     * @param string $sub_id  PayPal subscription id
     * @param int    $user_id User the subscription was bought for
     *
     * @return void
     */
    private function webhook( $type, $sub_id, $user_id, array $resource = null ) {
        update_option( 'wpuf_payment', [ 'paypal_webhook_id' => 'WH-TEST' ] );
        update_option( 'wpuf_paypal_site_key', 'SITEKEY' );

        // The transmission headers, keyed the way the gateway reads them (getallheaders() names).
        foreach ( [ 'id', 'time', 'sig' ] as $part ) {
            $_SERVER[ 'PAYPAL-TRANSMISSION-' . strtoupper( $part ) ] = 'x';
        }

        $_SERVER['PAYPAL-CERT-URL']  = 'https://api.paypal.com/cert';
        $_SERVER['PAYPAL-AUTH-ALGO'] = 'SHA256withRSA';

        $event = [
            'id'         => 'WH-' . wp_generate_password( 8, false ),
            'event_type' => $type,
            'resource'   => null !== $resource ? $resource : [
                'id'        => $sub_id,
                'custom_id' => wp_json_encode( [ 'user_id' => $user_id, 's' => 'SITEKEY' ] ),
            ],
        ];

        // PHPUnit printed output already, so the webhook's own header() calls only warn here.
        set_error_handler(
            function ( $errno, $message ) {
                return false !== strpos( $message, 'Cannot modify header information' );
            },
            E_WARNING
        );
        ob_start();
        ( new Paypal() )->process_webhook( wp_json_encode( $event ) );
        $answer = ob_get_clean();
        restore_error_handler();

        $this->assertStringContainsString( 'Webhook processed successfully', $answer );
        $this->assertNotEmpty( preg_grep( '#^https://api-m\.(sandbox\.)?paypal\.com/v1/notifications/verify-webhook-signature$#', $this->requests ), 'verified on the api-m host' );
    }

    /**
     * A cancelled, suspended or expired PayPal subscription leaves alone the
     * pack the member holds now when that pack was bought later: through
     * another subscription or another way (no PayPal subscription id).
     */
    public function test_an_old_subscriptions_cancel_leaves_the_pack_bought_since() {
        $new_pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );

        $member = self::factory()->user->create();
        $held   = [ 'pack_id' => $new_pack, 'profile_id' => 'I-NEW', 'status' => 'completed' ];
        update_user_meta( $member, '_wpuf_subscription_pack', $held );

        $this->webhook( 'BILLING.SUBSCRIPTION.CANCELLED', 'I-OLD', $member );
        $this->webhook( 'BILLING.SUBSCRIPTION.SUSPENDED', 'I-OLD', $member );
        $this->assertSame( $held, get_user_meta( $member, '_wpuf_subscription_pack', true ), 'a pack of another subscription' );

        $bought_by_bank = [ 'pack_id' => $new_pack, 'status' => 'completed' ];
        update_user_meta( $member, '_wpuf_subscription_pack', $bought_by_bank );

        $this->webhook( 'BILLING.SUBSCRIPTION.CANCELLED', 'I-OLD', $member );
        $this->assertSame( $bought_by_bank, get_user_meta( $member, '_wpuf_subscription_pack', true ), 'a pack bought another way' );
    }

    /**
     * A cancel of the subscription behind the member's pack cancels the pack;
     * with no pack left, the cancel is recorded as before.
     */
    public function test_a_cancel_of_the_current_subscription_cancels_the_pack() {
        $pack   = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        $member = self::factory()->user->create();
        update_user_meta( $member, '_wpuf_subscription_pack', [ 'pack_id' => $pack, 'profile_id' => 'I-CUR', 'status' => 'completed' ] );

        $this->webhook( 'BILLING.SUBSCRIPTION.CANCELLED', 'I-CUR', $member );
        $this->assertSame( 'cancel', get_user_meta( $member, '_wpuf_subscription_pack', true )['status'] );

        $no_pack = self::factory()->user->create();
        $this->webhook( 'BILLING.SUBSCRIPTION.CANCELLED', 'I-GONE', $no_pack );
        $this->assertSame( 'cancel', get_user_meta( $no_pack, '_wpuf_subscription_pack', true )['status'] );
    }

    /** A completed payment row, as a gateway records it. */
    private function paid( $transaction_id, $cost, $tax = 0 ) {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'wpuf_transaction',
            [
                'user_id'        => self::factory()->user->create(),
                'status'         => 'completed',
                'cost'           => $cost,
                'subtotal'       => $cost,
                'tax'            => $tax,
                'pack_id'        => 0,
                'payment_type'   => 'PayPal',
                'transaction_id' => $transaction_id,
                'created'        => current_time( 'mysql' ),
            ]
        );

        return (int) $wpdb->insert_id;
    }

    /** A PayPal refund of a capture, as the PAYMENT.CAPTURE.REFUNDED webhook carries it. */
    private function capture_refund( $capture_id, $refunded_so_far ) {
        return [
            'id'                       => 'REF-' . wp_generate_password( 6, false ),
            'status'                   => 'COMPLETED',
            'amount'                   => [ 'value' => (string) $refunded_so_far, 'currency_code' => 'USD' ],
            'seller_payable_breakdown' => [ 'total_refunded_amount' => [ 'value' => (string) $refunded_so_far ] ],
            'links'                    => [ [ 'rel' => 'up', 'href' => 'https://api.paypal.com/v2/payments/captures/' . $capture_id ] ],
        ];
    }

    /**
     * A full refund made in PayPal marks the payment refunded (it leaves the
     * revenue totals) and leaves the member's pack alone; listeners hear of
     * it once, however often PayPal resends the event.
     */
    public function test_a_full_refund_marks_the_payment_refunded_and_keeps_the_pack() {
        $row    = $this->paid( 'CAP-FULL', 10, 1.5 );
        $member = (int) Stores::transactions()->read( $row )->user_id;
        $pack   = [ 'pack_id' => 9, 'status' => 'completed', 'recurring' => 'no' ];
        update_user_meta( $member, '_wpuf_subscription_pack', $pack );
        $heard = [];
        add_action(
            'wpuf_payment_refunded', function ( $payment, $gateway, $refunded, $full ) use ( &$heard ) {
                $heard[] = [ $payment->transaction_id, $gateway, $refunded, $full ];
            }, 10, 4
        );

        $this->webhook( 'PAYMENT.CAPTURE.REFUNDED', '', 0, $this->capture_refund( 'CAP-FULL', 11.5 ) );
        $this->webhook( 'PAYMENT.CAPTURE.REFUNDED', '', 0, $this->capture_refund( 'CAP-FULL', 11.5 ) );

        $this->assertSame( 'refunded', Stores::transactions()->read( $row )->status );
        $this->assertSame( $pack, get_user_meta( $member, '_wpuf_subscription_pack', true ) );
        $this->assertSame( [ [ 'CAP-FULL', 'paypal', 11.5, true ] ], $heard );
    }

    /**
     * A partial refund keeps the payment completed (the rest was paid) and
     * tells listeners how much was refunded.
     */
    public function test_a_partial_refund_keeps_the_payment_completed() {
        $row   = $this->paid( 'CAP-PART', 10 );
        $heard = [];
        add_action(
            'wpuf_payment_refunded', function ( $payment, $gateway, $refunded, $full ) use ( &$heard ) {
                $heard[] = [ $refunded, $full ];
            }, 10, 4
        );

        $this->webhook( 'PAYMENT.CAPTURE.REFUNDED', '', 0, $this->capture_refund( 'CAP-PART', 4 ) );

        $this->assertSame( 'completed', Stores::transactions()->read( $row )->status );
        $this->assertSame( [ [ 4.0, false ] ], $heard );
    }

    /**
     * A refunded subscription payment (PAYMENT.SALE.REFUNDED) marks that
     * renewal refunded; a refund of a payment this site never recorded
     * (another site on the same PayPal account) changes nothing here.
     */
    public function test_a_refunded_subscription_payment_is_marked_and_foreign_refunds_are_ignored() {
        $renewal = $this->paid( 'SALE-1', 20 );
        $other   = $this->paid( 'SALE-2', 20 );

        $this->webhook( 'PAYMENT.SALE.REFUNDED', '', 0, [ 'id' => 'R1', 'state' => 'completed', 'sale_id' => 'SALE-1', 'amount' => [ 'total' => '20.00', 'currency' => 'USD' ] ] );
        $this->webhook( 'PAYMENT.SALE.REFUNDED', '', 0, [ 'id' => 'R2', 'state' => 'completed', 'sale_id' => 'SALE-OF-ANOTHER-SITE', 'amount' => [ 'total' => '20.00', 'currency' => 'USD' ] ] );

        $this->assertSame( 'refunded', Stores::transactions()->read( $renewal )->status );
        $this->assertSame( 'completed', Stores::transactions()->read( $other )->status );
    }

    /**
     * A member who switches from recurring pack A to pack B keeps B when a
     * renewal of A still arrives: the payment is recorded, A is cancelled at
     * PayPal by its own id, and B's subscription is not touched.
     */
    public function test_a_renewal_of_a_replaced_subscription_keeps_the_new_pack_and_cancels_the_old() {
        $meta = [ '_billing_amount' => '20', '_recurring_pay' => 'yes', '_cycle_period' => 'month', '_billing_cycle_number' => '1' ];
        $old  = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish', 'post_title' => 'Old plan' ] );
        $new  = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish', 'post_title' => 'New plan' ] );

        foreach ( [ $old, $new ] as $pack ) {
            foreach ( $meta as $key => $value ) {
                update_post_meta( $pack, $key, $value );
            }
        }

        $member = self::factory()->user->create();
        wpuf_get_user( $member )->subscription()->add_pack( $old, 'I-OLDPLAN', true, 'completed' );
        wpuf_get_user( $member )->subscription()->add_pack( $new, 'I-NEWPLAN', true, 'completed' );

        \WeDevs\Wpuf\Frontend\Payment::insert_payment(
            [
                'user_id'        => $member,
                'status'         => 'completed',
                'subtotal'       => 20,
                'cost'           => 20,
                'tax'            => 0,
                'post_id'        => 0,
                'pack_id'        => $old,
                'payer_first_name' => 'Member',
                'payer_last_name'  => 'One',
                'payer_address'    => '',
                'payer_email'    => 'member@example.test',
                'payment_type'   => 'PayPal',
                'transaction_id' => 'SALE-OLD-RENEWAL',
                'profile_id'     => 'I-OLDPLAN',
                'created'        => current_time( 'mysql' ),
            ],
            'SALE-OLD-RENEWAL',
            true
        );

        $pack = get_user_meta( $member, '_wpuf_subscription_pack', true );
        $this->assertSame( $new, (int) $pack['pack_id'], 'the new pack stays' );
        $this->assertSame( 'I-NEWPLAN', $pack['profile_id'] );
        $this->assertNotNull( Stores::transactions()->find_by_transaction_id( 'SALE-OLD-RENEWAL' ), 'the payment is recorded' );
        $this->assertNotEmpty( preg_grep( '#/billing/subscriptions/I-OLDPLAN/cancel$#', $this->requests ), 'the old subscription is cancelled' );
        $this->assertEmpty( preg_grep( '#I-NEWPLAN#', $this->requests ), 'the new one is not touched' );
    }
}
