<?php
/**
 * Store methods that took over the queries of the admin Dashboard, the
 * setup checks, the wizard pages and the subscription screens
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Stores\Stores;

/**
 * The queries moved out of controllers and services into the stores.
 */
class DataAccessStoresTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        global $wpdb;

        ( new \WeDevs\Wpuf\Installer() )->create_tables();
        $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_transaction" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /**
     * Dashboard tiles: forms per type, submissions, members and revenue per period.
     */
    public function test_dashboard_counts() {
        global $wpdb;

        self::factory()->post->create( [ 'post_type' => 'wpuf_forms' ] );
        self::factory()->post->create(
            [
                'post_type'   => 'wpuf_forms',
                'post_status' => 'draft',
            ]
        );
        self::factory()->post->create(
            [
                'post_type'   => 'wpuf_forms',
                'post_status' => 'trash',
            ]
        );

        $counts = wp_list_pluck( Stores::forms()->count_by_type( [ 'wpuf_forms', 'wpuf_profile' ] ), 'total', 'post_type' );
        $this->assertSame( [ 'wpuf_forms' => '2' ], $counts, 'trash left out, types without forms left out' );

        $start  = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
        $before = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
        $new    = self::factory()->post->create();
        $old    = self::factory()->post->create( [ 'post_date' => gmdate( 'Y-m-d H:i:s', time() - 45 * DAY_IN_SECONDS ) ] );
        self::factory()->post->create();
        Stores::submissions()->set_form_id( $new, 1 );
        Stores::submissions()->set_form_id( $old, 1 );

        $row = Stores::submissions()->period_counts( $start, $before );
        $this->assertSame( [ 1, 1, 2 ], [ (int) $row->current, (int) $row->previous, (int) $row->total ] );

        $users = Stores::users()->registered_counts( $start, $before );
        $this->assertGreaterThanOrEqual( 0, (int) $users->current );

        $wpdb->insert(
            $wpdb->prefix . 'wpuf_transaction',
            [
                'user_id'        => 1,
                'status'         => 'completed',
                'cost'           => '12.5',
                'transaction_id' => 'TX' . wp_rand(),
                'created'        => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
            ]
        );
        $wpdb->insert(
            $wpdb->prefix . 'wpuf_transaction',
            [
                'user_id'        => 1,
                'status'         => 'pending',
                'cost'           => '99',
                'transaction_id' => 'TX' . wp_rand(),
                'created'        => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
            ]
        );

        $revenue = Stores::transactions()->completed_revenue( $start, $before );
        $this->assertSame( 12.5, (float) $revenue->current, 'completed rows only' );
        $this->assertSame( 0.0, (float) $revenue->previous );
    }

    /**
     * PostStore: pages holding WPUF content, builder pages and page lookups.
     */
    public function test_post_store_page_reads() {
        $page  = self::factory()->post->create(
            [
                'post_type'    => 'page',
                'post_content' => '[wpuf_dashboard]',
            ]
        );
        $post  = self::factory()->post->create( [ 'post_content' => '<!-- wp:wpuf/post-form /-->' ] );
        $plain = self::factory()->post->create(
            [
                'post_type'    => 'page',
                'post_content' => 'nothing',
            ]
        );
        update_post_meta( $plain, '_elementor_edit_mode', 'builder' );

        $published = wp_list_pluck( Stores::posts()->published_with_wpuf_content(), 'post_type' );
        sort( $published );
        $this->assertSame( [ 'page', 'post' ], $published );
        $this->assertSame( [ (string) $page ], wp_list_pluck( Stores::posts()->pages_with_wpuf_shortcode(), 'ID' ) );
        $this->assertSame( [ $plain ], Stores::posts()->ids_with_meta( '_elementor_edit_mode', 'builder' ) );
        $this->assertSame( [], Stores::posts()->ids_with_meta( '_elementor_edit_mode', 'other' ) );
        $this->assertSame( [ $plain ], Stores::posts()->ids_with_meta( '_elementor_edit_mode' ) );
        $this->assertSame( [ $page, $plain ], wp_list_pluck( Stores::posts()->pages( 'ID' ), 'ID' ) );

        Stores::posts()->set_content( $plain, 'changed' );
        $this->assertSame( 'changed', get_post( $plain )->post_content );
        $this->assertNotContains( $post, wp_list_pluck( Stores::posts()->pages( 'title' ), 'ID' ) );
    }

    /**
     * SubscriptionStore: pack meta, published ids, recurring packs, coupon packs.
     */
    public function test_subscription_store_reads() {
        $pack  = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        $draft = self::factory()->post->create(
            [
                'post_type'   => 'wpuf_subscription',
                'post_status' => 'draft',
            ]
        );
        update_post_meta( $pack, '_total_feature_item', '3' );

        $this->assertSame( '3', Stores::subscriptions()->meta( $pack, '_total_feature_item' ) );
        $this->assertSame( [ $pack ], Stores::subscriptions()->published_ids() );
        $this->assertSame( 1, Stores::subscriptions()->published_count() );
        $this->assertFalse( Stores::subscriptions()->has_recurring() );

        update_post_meta( $draft, '_recurring_pay', 'yes' );
        $this->assertFalse( Stores::subscriptions()->has_recurring(), 'drafts do not count' );
        update_post_meta( $pack, '_recurring_pay', 'on' );
        $this->assertTrue( Stores::subscriptions()->has_recurring() );

        $coupon = self::factory()->post->create( [ 'post_type' => 'wpuf_coupon' ] );
        update_post_meta( $coupon, '_package', [ (string) $pack ] );
        $this->assertSame( [ $coupon => [ (string) $pack ] ], Stores::subscriptions()->coupon_packs() );
    }

    /**
     * SubmissionStore / UserStore: author counts and multi-row meta.
     */
    public function test_author_counts_and_meta_rows() {
        $user = self::factory()->user->create();
        self::factory()->post->create(
            [
                'post_author' => $user,
                'post_date'   => '2020-01-01 00:00:00',
            ]
        );
        $recent = self::factory()->post->create( [ 'post_author' => $user ] );

        $this->assertSame( 2, Stores::submissions()->author_count_since( $user, 'post', '' ) );
        $this->assertSame( 1, Stores::submissions()->author_count_since( $user, 'post', '2021-01-01 00:00:00' ) );

        add_post_meta( $recent, 'files', '1' );
        add_post_meta( $recent, 'files', '2' );
        $this->assertSame( [ '1', '2' ], Stores::submissions()->meta_values( $recent, 'files' ) );

        add_user_meta( $user, 'files', '3' );
        add_user_meta( $user, 'files', '4' );
        $this->assertSame( [ '3', '4' ], Stores::users()->meta_values( $user, 'files' ) );

        $this->assertSame( 0, Stores::users()->pending_approval_count() );
        update_user_meta( $user, 'wpuf_user_status', 'pending' );
        $this->assertSame( 1, Stores::users()->pending_approval_count() );

        Stores::users()->set_payment_error( $user, 'declined' );
        $this->assertSame( 'declined', Stores::users()->payment_error( $user ) );
        Stores::users()->delete_payment_error( $user );
        $this->assertSame( '', Stores::users()->payment_error( $user ) );
    }
}
