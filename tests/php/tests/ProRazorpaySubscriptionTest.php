<?php
/**
 * Pro Razorpay subscriptions: when Razorpay reports a member's subscription
 * cancelled, the pack ends with the period already paid (status cancel, no
 * renewals, expiry at the end of that period) instead of staying active.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Lib\Gateway\Razorpay_Webhook;

class ProRazorpaySubscriptionTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        $module = defined( 'WPUF_PRO_ROOT' ) ? WPUF_PRO_ROOT . '/modules/razorpay/includes/' : '';

        // The suite does not switch Pro modules on: load the gateway the webhook works with.
        foreach ( [ 'Razorpay_Gateway', 'Razorpay_Webhook' ] as $class ) {
            if ( $module && ! class_exists( 'WeDevs\Wpuf\Lib\Gateway\\' . $class ) && file_exists( $module . $class . '.php' ) ) {
                require_once $module . $class . '.php';
            }
        }

        if ( ! class_exists( Razorpay_Webhook::class ) ) {
            $this->markTestSkipped( 'Pro Razorpay is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        ( new \WeDevs\Wpuf\Installer() )->create_tables();
    }

    public function test_a_cancelled_subscription_ends_the_pack_with_the_paid_period() {
        $pack   = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );
        $member = self::factory()->user->create();
        update_user_meta( $member, '_wpuf_subscription_pack', [ 'pack_id' => $pack, 'recurring' => 'yes', 'expire' => '', 'status' => 'completed' ] );
        update_user_meta( $member, '_wpuf_razorpay_subscription_id', 'sub_MEMBER1' );

        $paid_until = time() + DAY_IN_SECONDS;
        $body       = wp_json_encode(
            [
                'event'   => 'subscription.cancelled',
                'payload' => [
                    'subscription' => [
                        'entity' => [
                            'id'          => 'sub_MEMBER1',
                            'current_end' => $paid_until,
                            'notes'       => [ 'user_id' => $member ],
                        ],
                    ],
                ],
            ]
        );

        $response = ( new Razorpay_Webhook( 'whsec', null ) )->process( $body, hash_hmac( 'sha256', $body, 'whsec' ) );
        $this->assertSame( 200, $response->get_status() );

        $held = get_user_meta( $member, '_wpuf_subscription_pack', true );
        $this->assertSame( $pack, (int) $held['pack_id'] );
        $this->assertSame( 'cancel', $held['status'] );
        $this->assertSame( 'no', $held['recurring'] );
        $this->assertSame( gmdate( 'Y-m-d H:i:s', $paid_until ), $held['expire'] );
    }
}
