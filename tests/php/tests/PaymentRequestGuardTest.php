<?php
/**
 * The payment handler only sends a post or a pack to a gateway the checkout
 * offers, and takes the billing address only as a list of parts.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Payment;

class PaymentRequestGuardTest extends WP_UnitTestCase {

    private $sent;

    public function set_up() {
        parent::set_up();

        $this->sent = null;
        add_action(
            'wpuf_gateway_test',
            function ( $vars ) {
                $this->sent = $vars;
            }
        );
        // The checkout offers the test gateway.
        add_filter(
            'wpuf_checkout_gateways',
            function ( $gateways ) {
                return $gateways + [ 'test' => [ 'label' => 'Test' ] ];
            }
        );
        wp_set_current_user( self::factory()->user->create() );
    }

    public function tear_down() {
        $_POST    = [];
        $_REQUEST = [];
        remove_all_filters( 'wpuf_checkout_gateways' );
        delete_option( 'wpuf_payment' );
        parent::tear_down();
    }

    private function pay( array $extra ) {
        $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish', 'post_title' => 'Gold' ] );
        update_post_meta( $pack, '_billing_amount', '9.99' );

        $_POST    = array_merge(
            [
                'action'              => 'wpuf_pay',
                '_wpnonce'            => wp_create_nonce( 'wpuf_payment_gateway' ),
                'type'                => 'pack',
                'pack_id'             => $pack,
                'wpuf_payment_method' => 'test',
            ],
            $extra
        );
        $_REQUEST = $_POST;

        // The handler only, without its hooks.
        ( new ReflectionClass( Payment::class ) )->newInstanceWithoutConstructor()->send_to_gateway();
    }

    public function test_an_unknown_type_is_refused() {
        try {
            $this->pay( [ 'type' => 'ticket' ] );
            $this->fail( 'expected wp_die' );
        } catch ( WPDieException $e ) {
            $this->assertNull( $this->sent );
        }
    }

    public function test_a_single_value_billing_address_is_ignored() {
        $this->pay( [ 'billing_address' => 'Main street' ] );

        $this->assertNotNull( $this->sent, 'the pack still goes to the gateway' );
        $this->assertNotContains( 'Main street', (array) get_user_meta( get_current_user_id(), 'wpuf_address_fields', true ), 'the stored address is the user\'s own, not the stray value' );
    }

    public function test_a_gateway_the_checkout_does_not_offer_is_refused() {
        try {
            $this->pay( [ 'wpuf_payment_method' => 'bank' ] );
            $this->fail( 'expected wp_die' );
        } catch ( WPDieException $e ) {
            $this->assertNull( $this->sent, 'Bank is not ticked' );
        }
    }

    public function test_the_payments_switch_off_does_not_stop_an_offered_gateway() {
        // As the classic page: "Enable Payments" off only shapes the admin menus.
        update_option( 'wpuf_payment', [ 'enable_payment' => 'off' ] );
        $this->pay( [] );

        $this->assertNotNull( $this->sent );
    }
}
