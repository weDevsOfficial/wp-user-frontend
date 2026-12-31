<?php
/**
 * The classic payment form sends only a purchasable (published) pack to a
 * gateway, as the new UI's Payment::send_to_gateway() does.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Legacy\Frontend\Payment;

class LegacyPaymentPackGuardTest extends WP_UnitTestCase {

    private $sent;

    private $gateway_filter;

    public function set_up() {
        parent::set_up();

        $this->sent = null;
        add_action(
            'wpuf_gateway_test',
            function ( $vars ) {
                $this->sent = $vars;
            }
        );
        // A checkout gateway the site has turned on: the classic handler refuses any other (wpuf-pro#2005).
        $this->gateway_filter = function ( $gateways ) {
            $gateways['test'] = [
                'admin_label'    => 'Test',
                'checkout_label' => 'Test',
            ];

            return $gateways;
        };
        add_filter( 'wpuf_payment_gateways', $this->gateway_filter );
        update_option( 'wpuf_payment', [ 'active_gateways' => [ 'test' => 'test' ] ] );
        wp_set_current_user( self::factory()->user->create() );
    }

    public function tear_down() {
        remove_all_actions( 'wpuf_gateway_test' );
        remove_filter( 'wpuf_payment_gateways', $this->gateway_filter );
        delete_option( 'wpuf_payment' );
        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    private function pay( $pack_id, array $extra = [] ) {
        $_POST    = $extra + [
            'action'              => 'wpuf_pay',
            '_wpnonce'            => wp_create_nonce( 'wpuf_payment_gateway' ),
            'type'                => 'pack',
            'pack_id'             => $pack_id,
            'wpuf_payment_method' => 'test',
        ];
        $_REQUEST = $_POST;

        // The handler only, without its hooks.
        ( new ReflectionClass( Payment::class ) )->newInstanceWithoutConstructor()->send_to_gateway();
    }

    private function pack( $status ) {
        $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => $status, 'post_title' => 'Gold' ] );
        update_post_meta( $pack, '_billing_amount', '9.99' );

        return $pack;
    }

    public function test_published_pack_goes_to_the_gateway() {
        $pack = $this->pack( 'publish' );

        $this->pay( $pack );

        $this->assertSame( $pack, $this->sent['item_number'] );
        $this->assertSame( '9.99', (string) $this->sent['price'] );
    }

    public function test_gateway_the_site_does_not_offer_is_refused() {
        $pack = $this->pack( 'publish' );

        update_option( 'wpuf_payment', [ 'active_gateways' => [] ] );

        try {
            $this->pay( $pack );
            $this->fail( 'expected wp_die' );
        } catch ( WPDieException $e ) {
            $this->assertNull( $this->sent );
        }
    }

    public function test_unpublished_pack_or_other_post_is_refused() {
        foreach ( [ $this->pack( 'draft' ), self::factory()->post->create() ] as $id ) {
            try {
                $this->pay( $id );
                $this->fail( 'expected wp_die' );
            } catch ( WPDieException $e ) {
                $this->assertNull( $this->sent );
            }
        }
    }

    /**
     * A saved draft whose form charges nothing any more is not paid for, whatever the earlier setting left on it.
     */
    public function test_a_draft_is_paid_for_only_while_its_form_charges() {
        $settings = [ 'post_type' => 'post', 'choose_payment_option' => 'enable_pay_per_post', 'pay_per_post_cost' => '5' ];
        $form     = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );
        $post     = self::factory()->post->create( [ 'post_author' => get_current_user_id(), 'post_status' => 'draft' ] );
        update_post_meta( $post, '_wpuf_form_id', $form );
        update_post_meta( $post, '_wpuf_draft_pending', 1 );
        update_post_meta( $post, '_wpuf_payment_status', 'pending' );

        update_post_meta( $form, 'wpuf_form_settings', $settings + [ 'payment_options' => 'on' ] );
        $this->pay( 0, [ 'type' => 'post', 'post_id' => $post ] );
        $this->assertSame( $post, $this->sent['item_number'], 'the form charges' );

        $this->sent = null;
        update_post_meta( $form, 'wpuf_form_settings', $settings + [ 'payment_options' => 'off' ] );

        try {
            $this->pay( 0, [ 'type' => 'post', 'post_id' => $post ] );
            $this->fail( 'expected wp_die' );
        } catch ( WPDieException $e ) {
            $this->assertNull( $this->sent );
        }
    }
}
