<?php
/**
 * Plan, subscriber, transaction and coupon lists run in constant queries (no N+1).
 *
 * @package WP_User_Frontend
 */

/**
 * @coversNothing
 */
class QueryCountCommerceTest extends WP_UnitTestCase {

    use WPUF_Query_Count;

    /**
     * Admin.
     *
     * @var int
     */
    private $admin;

    public function set_up() {
        global $wpdb;

        parent::set_up();

        ( new \WeDevs\Wpuf\Installer() )->create_tables();
        $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_transaction" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_subscribers" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        $this->admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
        wp_set_current_user( $this->admin );
        $GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a fresh server with every route.
    }

    /**
     * A plan with the meta the cards read.
     *
     * @return int
     */
    private function pack() {
        $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription', 'post_status' => 'publish' ] );

        update_post_meta( $pack, '_billing_amount', '10' );
        update_post_meta( $pack, '_expiration_number', '1' );
        update_post_meta( $pack, '_expiration_period', 'month' );
        update_post_meta( $pack, '_post_type_name', [ 'post' => '10', 'page' => '-1' ] );
        update_post_meta( $pack, '_recurring_pay', 'no' );
        update_post_meta( $pack, '_sort_order', 1 );

        return $pack;
    }

    /**
     * A user on a plan: subscribers row, pack meta and a payment.
     *
     * @param int    $pack   Plan
     * @param string $status Subscribers status
     *
     * @return int User
     */
    private function subscriber( $pack, $status = 'Completed' ) {
        global $wpdb;

        $user = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        update_user_meta( $user, '_wpuf_subscription_pack', [ 'pack_id' => $pack, 'posts' => [ 'post' => '5' ], 'total_feature_item' => '1', 'expire' => '2030-01-01 00:00:00' ] );
        update_user_meta( $user, 'first_name', 'First' . $user );

        $wpdb->insert( $wpdb->prefix . 'wpuf_subscribers', [ 'user_id' => $user, 'name' => 'U' . $user, 'subscribtion_id' => $pack, 'subscribtion_status' => $status, 'gateway' => 'paypal', 'transaction_id' => 'TX' . $user, 'starts_from' => '2026-09-01 10:00:00', 'expire' => 'unlimited' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        $this->transaction( $user, $pack );

        return $user;
    }

    /**
     * A completed payment row.
     *
     * @param int $user User
     * @param int $pack Plan
     * @param int $post Post paid for
     *
     * @return void
     */
    private function transaction( $user, $pack, $post = 0 ) {
        global $wpdb;

        $wpdb->insert( $wpdb->prefix . 'wpuf_transaction', [ 'user_id' => $user, 'status' => 'completed', 'cost' => '10', 'tax' => '1', 'post_id' => $post, 'pack_id' => $pack, 'payer_email' => 'p@example.com', 'payment_type' => 'Paypal', 'transaction_id' => 'TX' . $user . '-' . $pack . '-' . $post, 'created' => current_time( 'mysql' ) ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    public function test_plans_list() {
        $this->assertConstantQueries(
            function ( $n ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $pack = $this->pack();
                    $this->subscriber( $pack );
                    $this->subscriber( $pack, 'Cancel' );
                }
            },
            function () {
                foreach ( $this->rest_get( 'wpuf_subscription', [ 'per_page' => 50 ] )->get_data()['subscriptions'] as $plan ) {
                    $this->assertSame( [ 'total' => 2, 'cancelled' => 1 ], $plan->subscriber_counts );
                }
            }
        );
    }

    public function test_plan_subscribers_list() {
        $pack = $this->pack();

        $this->assertConstantQueries(
            function ( $n ) use ( $pack ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $this->subscriber( $pack );
                }
            },
            function () use ( $pack ) { $this->assertSame( 200, $this->rest_get( "admin/subscriptions/{$pack}/subscribers", [ 'per_page' => 50 ] )->get_status() ); }
        );
    }

    public function test_plan_subscriber_count() {
        $pack = $this->pack();

        $this->assertConstantQueries(
            function ( $n ) use ( $pack ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $this->subscriber( $pack );
                }
            },
            function () use ( $pack ) { $this->assertSame( 200, $this->rest_get( 'wpuf_subscription/subscribers', [ 'subscription_id' => $pack ] )->get_status() ); }
        );
    }

    public function test_transactions_list() {
        $this->assertConstantQueries(
            function ( $n ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $user = $this->subscriber( $this->pack() );
                    $this->transaction( $user, 0, self::factory()->post->create( [ 'post_author' => $user ] ) );

                    $order = self::factory()->post->create( [ 'post_type' => 'wpuf_order', 'post_status' => 'publish', 'post_author' => $user ] );
                    update_post_meta( $order, '_data', [ 'user_info' => [ 'id' => $user, 'email' => 'o@example.com' ], 'price' => '5', 'type' => 'pack', 'item_number' => $this->pack(), 'tax' => 0 ] );
                }
            },
            function () { $this->assertSame( 200, $this->rest_get( 'admin/transactions', [ 'per_page' => 100 ] )->get_status() ); }
        );
    }

    public function test_setup_subscription_checks() {
        $this->assertConstantQueries(
            function ( $n ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $this->pack();
                }
            },
            function () { $this->assertSame( 200, $this->rest_get( 'admin/setup/subscriptions' )->get_status() ); }
        );
    }

    public function test_admin_dashboard() {
        $this->assertConstantQueries(
            function ( $n ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $user = $this->subscriber( $this->pack() );
                    $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );
                    $post = self::factory()->post->create( [ 'post_author' => $user ] );
                    update_post_meta( $post, '_wpuf_form_id', $form );
                }
            },
            function () { $this->assertSame( 200, $this->rest_get( 'admin/dashboard' )->get_status() ); }
        );
    }

    public function test_coupons_list() {
        if ( ! post_type_exists( 'wpuf_coupon' ) && ! class_exists( 'WeDevs\Wpuf\Pro\Platform\Coupons\CouponStore' ) ) {
            $this->markTestSkipped( 'Coupons are Pro' );
        }

        $this->assertConstantQueries(
            function ( $n ) {
                for ( $i = 0; $i < $n; $i++ ) {
                    $coupon = self::factory()->post->create( [ 'post_type' => 'wpuf_coupon', 'post_status' => 'publish', 'post_author' => self::factory()->user->create() ] );
                    update_post_meta( $coupon, '_code', 'C' . $coupon );
                    update_post_meta( $coupon, '_type', 'amount' );
                    update_post_meta( $coupon, '_amount', '5' );
                    update_post_meta( $coupon, '_package', [ $this->pack() ] );
                    update_post_meta( $coupon, '_coupon_used', '1' );
                }
            },
            function () { $this->assertSame( 200, $this->rest_get( 'admin/coupons', [ 'per_page' => 100 ] )->get_status() ); }
        );
    }
}
