<?php
/**
 * Stripe (Pro): a refund made in the Stripe dashboard (the charge.refunded
 * webhook) marks the site's payment refunded once the charge is fully
 * refunded, for a one-time payment (stored by payment intent) and a
 * subscription payment (stored by invoice). The member's pack is not changed.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\Stores;

class ProStripeRefundTest extends WP_UnitTestCase {

    private $stripe;

    public function set_up() {
        parent::set_up();

        $file = defined( 'WPUF_PRO_ROOT' ) ? WPUF_PRO_ROOT . '/modules/stripe/includes/stripe.php' : '';

        if ( ! class_exists( 'WP_User_Frontend_Pro' ) || ! $file || ! file_exists( $file ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        if ( ! class_exists( 'WPUF_Gateway_Stripe' ) ) {
            require_once $file;
        }

        ( new \WeDevs\Wpuf\Installer() )->create_tables();

        // The gateway without booting the module (no Stripe API calls, no hooks).
        $this->stripe = ( new ReflectionClass( 'WPUF_Gateway_Stripe' ) )->newInstanceWithoutConstructor();
    }

    private function paid( $transaction_id, $cost ) {
        global $wpdb;

        $wpdb->insert(
            $wpdb->prefix . 'wpuf_transaction',
            [
                'user_id'        => self::factory()->user->create(),
                'status'         => 'completed',
                'cost'           => $cost,
                'subtotal'       => $cost,
                'tax'            => 0,
                'payment_type'   => 'Stripe',
                'transaction_id' => $transaction_id,
                'created'        => current_time( 'mysql' ),
            ]
        );

        return (int) $wpdb->insert_id;
    }

    /** A charge object as the charge.refunded event carries it (amounts in cents). */
    private function charge( array $fields ) {
        return (object) array_merge( [ 'id' => 'ch_1', 'currency' => 'usd', 'payment_intent' => null, 'invoice' => null, 'amount_refunded' => 0, 'refunded' => false ], $fields );
    }

    public function test_a_fully_refunded_one_time_payment_is_marked_refunded() {
        $row    = $this->paid( 'pi_123', 25 );
        $member = (int) Stores::transactions()->read( $row )->user_id;
        update_user_meta( $member, '_wpuf_subscription_pack', [ 'pack_id' => 4, 'status' => 'completed' ] );

        $this->stripe->handle_charge_refunded( $this->charge( [ 'payment_intent' => 'pi_123', 'amount_refunded' => 2500, 'refunded' => true ] ) );

        $this->assertSame( 'refunded', Stores::transactions()->read( $row )->status );
        $this->assertSame( 4, (int) get_user_meta( $member, '_wpuf_subscription_pack', true )['pack_id'], 'the pack stays' );
    }

    public function test_a_subscription_payment_is_found_by_its_invoice_and_partial_refunds_change_nothing() {
        $renewal = $this->paid( 'in_456', 30 );

        $this->stripe->handle_charge_refunded( $this->charge( [ 'payment_intent' => 'pi_not_stored', 'invoice' => 'in_456', 'amount_refunded' => 1000, 'refunded' => false ] ) );
        $this->assertSame( 'completed', Stores::transactions()->read( $renewal )->status, 'partly refunded' );

        $this->stripe->handle_charge_refunded( $this->charge( [ 'payment_intent' => 'pi_not_stored', 'invoice' => 'in_456', 'amount_refunded' => 3000, 'refunded' => true ] ) );
        $this->assertSame( 'refunded', Stores::transactions()->read( $renewal )->status );
    }
}
