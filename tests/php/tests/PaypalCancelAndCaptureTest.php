<?php
/**
 * PayPal: a user cancel cancels that buyer's subscription and never
 * deactivates the shared billing plan; a capture is recorded only when it
 * matches the amount the site put on the order (orders without a stored
 * amount are recorded as before).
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
        parent::tear_down();
    }

    public function fake_paypal( $pre, $args, $url ) {
        $this->requests[] = $url;

        if ( false !== strpos( $url, '/oauth2/token' ) ) {
            return [ 'headers' => [], 'body' => wp_json_encode( [ 'access_token' => 'tok' ] ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => null ];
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
}
