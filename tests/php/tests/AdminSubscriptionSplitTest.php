<?php
/**
 * Admin_Subscription split: facade hooks, groups, store reads
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Admin\Admin_Subscription;
use WeDevs\Wpuf\Admin\Subscriptions\Pack_Fields;
use WeDevs\Wpuf\Admin\Subscriptions\Pack_Screen;
use WeDevs\Wpuf\Admin\Subscriptions\User_Profile;
use WeDevs\Wpuf\Platform\Stores\Stores;

/**
 * The facade keeps every hook on itself; the pack post type has no WordPress screens; the sort order migration writes through the subscription store.
 */
class AdminSubscriptionSplitTest extends WP_UnitTestCase {

    /**
     * Hooks the constructor adds (hook, method).
     *
     * @var array
     */
    const HOOKS = [
        [ 'wpuf_subscription_additional_fields', 'third_party_cpt_options' ],
        [ 'show_user_profile', 'profile_subscription_details' ],
        [ 'edit_user_profile', 'profile_subscription_details' ],
        [ 'personal_options_update', 'profile_subscription_update' ],
        [ 'edit_user_profile_update', 'profile_subscription_update' ],
        [ 'wpuf_load_subscription_page', 'remove_notices' ],
        [ 'wpuf_load_subscription_page', 'enqueue_admin_scripts' ],
        [ 'admin_init', 'set_default_sort_order_for_existing_subscriptions' ],
    ];

    /**
     * Every hook stays on the facade with a facade callable, and every public method is delegated to a group.
     */
    public function test_facade_keeps_the_hooks_and_every_public_method() {
        $admin = new Admin_Subscription();

        foreach ( self::HOOKS as $hook ) {
            $this->assertNotFalse( has_action( $hook[0], [ $admin, $hook[1] ] ), $hook[0] . ' -> ' . $hook[1] );
            remove_action( $hook[0], [ $admin, $hook[1] ] );
        }

        $groups = [];

        foreach ( [ Pack_Fields::class, Pack_Screen::class, User_Profile::class ] as $group ) {
            foreach ( ( new ReflectionClass( $group ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
                if ( '__construct' !== $method->getName() ) {
                    $groups[ $method->getName() ] = $group;
                }
            }
        }

        foreach ( ( new ReflectionClass( Admin_Subscription::class ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
            if ( '__construct' !== $method->getName() ) {
                $this->assertArrayHasKey( $method->getName(), $groups, $method->getName() . ' has a group' );
            }
        }

        // 25 of the old class, less the 10 classic editor methods, the two classic editor option
        // helpers and the admin-ajax delete_user_package(), plus remove_user_pack() (REST admin/users/{id}/pack).
        $this->assertCount( 13, $groups );
    }

    /**
     * Packs have no WordPress post screens (edit.php / post.php): the React screen manages them.
     */
    public function test_pack_post_type_has_no_wp_screens() {
        $type = get_post_type_object( 'wpuf_subscription' );

        $this->assertNotNull( $type );
        $this->assertFalse( $type->show_ui );
        $this->assertTrue( $type->public );
        $this->assertTrue( $type->show_in_rest );
    }

    /**
     * The sort order migration sets 1 on packs without an order, through the store, once (transient).
     */
    public function test_sort_order_migration_runs_through_the_store_once() {
        delete_transient( 'wpuf_sort_order_migration_done' );
        $admin   = ( new ReflectionClass( Admin_Subscription::class ) )->newInstanceWithoutConstructor();
        $missing = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        $zero    = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        $kept    = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        update_post_meta( $zero, '_sort_order', 0 );
        update_post_meta( $kept, '_sort_order', 7 );

        $admin->set_default_sort_order_for_existing_subscriptions();

        $this->assertSame( '1', get_post_meta( $missing, '_sort_order', true ) );
        $this->assertSame( '1', get_post_meta( $zero, '_sort_order', true ) );
        $this->assertSame( '7', get_post_meta( $kept, '_sort_order', true ) );
        $this->assertTrue( (bool) get_transient( 'wpuf_sort_order_migration_done' ) );
        $this->assertSame( 0, Stores::subscriptions()->set_default_sort_order(), 'nothing left to migrate' );
        delete_transient( 'wpuf_sort_order_migration_done' );
    }

    /**
     * wpuf-pro#2119: a pack an administrator gives on the profile screen is a recorded payment, once.
     */
    public function test_a_pack_given_on_the_profile_screen_is_recorded() {
        global $wpdb;

        $user = self::factory()->user->create();
        $pack = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        update_post_meta( $pack, '_billing_amount', '25' );
        update_post_meta( $pack, '_expiration_number', '30' );
        update_post_meta( $pack, '_expiration_period', 'day' );
        update_post_meta( $pack, '_recurring_pay', 'no' );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        $_POST    = [
            'pack_id'                 => (string) $pack,
            'wpuf-subscription-nonce' => wp_create_nonce( 'update-profile_' . $user ),
        ];
        $_REQUEST = $_POST;
        $profile  = ( new ReflectionClass( User_Profile::class ) )->newInstanceWithoutConstructor();

        ob_start();
        $profile->profile_subscription_update( $user );
        $profile->profile_subscription_update( $user );

        // No pack chosen, and a pack that was deleted or moved to the trash while the screen was open.
        $gone = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        wp_delete_post( $gone, true );
        $trashed = self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] );
        wp_trash_post( $trashed );

        foreach ( [ '-1', (string) $gone, (string) $trashed ] as $choice ) {
            $_POST['pack_id'] = $choice;
            $profile->profile_subscription_update( $user );
        }

        ob_end_clean();
        $_POST    = [];
        $_REQUEST = [];

        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, cost, pack_id, payment_type FROM {$wpdb->prefix}wpuf_transaction WHERE user_id = %d", $user ), ARRAY_A );

        $this->assertCount( 1, $rows );
        $this->assertSame( [ 'completed', 25.0, $pack, 'bank' ], [ $rows[0]['status'], (float) $rows[0]['cost'], (int) $rows[0]['pack_id'], $rows[0]['payment_type'] ] );
        $this->assertSame( $pack, (int) get_user_meta( $user, '_wpuf_subscription_pack', true )['pack_id'] );
    }
}
