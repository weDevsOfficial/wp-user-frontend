<?php
/**
 * Rules around a member's pack: the last featured slot comes back, a second
 * cancel changes nothing, a small payment is not a trial.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Admin\Subscriptions\Payment_Flow;
use WeDevs\Wpuf\Frontend\Payment;
use WeDevs\Wpuf\User_Subscription;
use WeDevs\Wpuf\WPUF_User;

class PackSmallRulesTest extends WP_UnitTestCase {

    public function tear_down() {
        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    /** Slots left before and after a featured post is unticked; -1 is unlimited. */
    public function slots() {
        return [ [ 0, 1 ], [ 2, 3 ], [ -1, -1 ] ];
    }

    /** @dataProvider slots */
    public function test_unticking_a_featured_post_gives_the_slot_back( $left, $after ) {
        $user = self::factory()->user->create();
        $post = self::factory()->post->create( [ 'post_author' => $user ] );
        stick_post( $post );
        update_post_meta( $post, '_wpuf_pack_featured', 1 );

        $sub = ( new User_Subscription( new WPUF_User( $user ) ) )->handle_featured_item( $post, [ 'total_feature_item' => $left ] );

        $this->assertSame( $after, $sub['total_feature_item'] );
        $this->assertFalse( is_sticky( $post ) );
    }

    /** @dataProvider no_pack */
    public function test_unticking_works_when_the_pack_is_gone( $stored ) {
        $user = self::factory()->user->create();
        $post = self::factory()->post->create( [ 'post_author' => $user ] );
        stick_post( $post );
        update_post_meta( $post, '_wpuf_pack_featured', 1 );

        $this->assertSame( $stored, ( new User_Subscription( new WPUF_User( $user ) ) )->handle_featured_item( $post, $stored ) );
        $this->assertFalse( is_sticky( $post ) );
    }

    public function test_a_post_the_pack_did_not_feature_stays_as_it_is() {
        $user = self::factory()->user->create();
        $post = self::factory()->post->create();
        stick_post( $post );

        $sub = ( new User_Subscription( new WPUF_User( $user ) ) )->handle_featured_item( $post, [ 'total_feature_item' => 0 ] );

        $this->assertSame( 0, $sub['total_feature_item'] );
        $this->assertTrue( is_sticky( $post ) );
    }

    public function no_pack() {
        return [ 'cancelled' => [ 'Cancel' ], 'never had one' => [ '' ] ];
    }

    /** @dataProvider no_pack */
    public function test_cancelling_without_a_pack_goes_back_and_changes_nothing( $stored ) {
        $user = self::factory()->user->create();
        wp_set_current_user( $user );
        update_user_meta( $user, '_wpuf_subscription_pack', $stored );
        $_POST                  = [ 'wpuf_cancel_subscription' => 'Cancel', 'user_id' => $user, 'gateway' => 'bank' ];
        $_REQUEST               = $_POST + [ '_wpnonce' => wp_create_nonce( 'wpuf-sub-cancel-' . $user ) ];
        $_SERVER['REQUEST_URI'] = '/account/';

        $back = '';
        add_filter(
            'wp_redirect',
            function ( $to ) use ( &$back ) {
                $back = $to;

                throw new RuntimeException( 'redirect' );
            }
        );

        $flow = ( new ReflectionClass( Payment_Flow::class ) )->newInstanceWithoutConstructor();

        try {
            $flow->user_subscription_cancel();
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'redirect', $e->getMessage() );
        }

        $this->assertSame( '/account/', $back );
        $this->assertSame( $stored, get_user_meta( $user, '_wpuf_subscription_pack', true ) );
    }

    public function payments() {
        return [ [ '0.50', 'subscription' ], [ '0.99', 'subscription' ], [ '5', 'subscription' ], [ '0', 'trial' ], [ '0.00', 'trial' ] ];
    }

    /** @dataProvider payments */
    public function test_only_a_payment_of_nothing_is_a_trial( $cost, $type ) {
        $kind = new ReflectionMethod( Payment::class, 'determine_user_payment_type' );
        $kind->setAccessible( true );

        $this->assertSame( $type, $kind->invoke( ( new ReflectionClass( Payment::class ) )->newInstanceWithoutConstructor(), [ 'cost' => $cost, 'pack_id' => 5 ] ) );
    }
}
