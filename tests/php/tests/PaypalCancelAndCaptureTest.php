<?php
/**
 * PayPal: a user cancel cancels that buyer's subscription and never
 * deactivates the shared billing plan.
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
}
