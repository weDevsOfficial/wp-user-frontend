<?php
/**
 * Pro content restriction: `the_content` also runs outside the loop (page
 * builders, widgets, REST, feeds) where there is no global post. It must hand
 * the content back untouched, with no "Attempt to read property ID on null"
 * warning, on the new and the classic UI. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProContentRestrictionNoPostTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( 'WP_User_Frontend_Pro' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }
    }

    /**
     * Both copies, without their hooks.
     *
     * @return array
     */
    public function copies() {
        return [
            'new UI'     => [ 'WeDevs\Wpuf\Pro\Frontend\Content_Restriction' ],
            'classic UI' => [ 'WeDevs\Wpuf\Pro\Legacy\Frontend\Content_Restriction' ],
        ];
    }

    /**
     * @dataProvider copies
     *
     * @param string $class Class name
     */
    public function test_no_global_post_returns_the_content_without_a_warning( $class ) {
        $GLOBALS['post'] = null;
        $warnings        = [];

        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
            function ( $errno, $message ) use ( &$warnings ) {
                $warnings[] = $message;

                return true;
            }
        );

        try {
            $out = ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor()->the_content( 'Hello' );
        } finally {
            restore_error_handler();
        }

        $this->assertSame( 'Hello', $out );
        $this->assertSame( [], $warnings );
    }

    /**
     * @dataProvider copies
     *
     * @param string $class Class name
     */
    public function test_a_post_without_restriction_is_unchanged( $class ) {
        $GLOBALS['post'] = get_post( self::factory()->post->create() );

        $this->assertSame( 'Hello', ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor()->the_content( 'Hello' ) );
    }

    /**
     * "Subscription users only": with no plan ticked any active subscription is enough, whichever plan.
     *
     * @dataProvider copies
     *
     * @param string $class Class name
     */
    public function test_subscription_users_only_needs_an_active_subscription( $class ) {
        $box   = ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
        $reads = function ( $pack, array $plans, $type = 'subscription', array $roles = [] ) use ( $box ) {
            $user = self::factory()->user->create( [ 'role' => 'subscriber' ] );

            if ( null !== $pack ) {
                update_user_meta( $user, '_wpuf_subscription_pack', $pack );
            }

            wp_set_current_user( $user );

            return 'Secret' === $box->content_filter( $type, 'Secret', $plans, $roles );
        };
        $pack  = function ( $expire ) {
            return [ 'pack_id' => 12, 'expire' => $expire, 'status' => 'completed' ];
        };
        $later = gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS );

        // The bulk edit saves a 0 when no plan is ticked.
        foreach ( [ [], [ 0 ] ] as $none ) {
            foreach ( [ $later, 'unlimited', '' ] as $expire ) {
                $this->assertTrue( $reads( $pack( $expire ), $none ), 'active: ' . $expire );
            }

            foreach ( [ null, '', 'Cancel', $pack( '2020-01-01 00:00:00' ), [ 'expire' => 'unlimited', 'pack_id' => 0 ] ] as $value ) {
                $this->assertFalse( $reads( $value, $none ) );
            }
        }

        $this->assertTrue( $reads( $pack( $later ), [ 12 ] ) );
        $this->assertFalse( $reads( $pack( $later ), [ 13 ] ) );
        $this->assertFalse( $reads( null, [ 13 ] ) );

        // The other audiences stay as they were.
        $this->assertTrue( $reads( null, [], 'loggedin' ) );
        $this->assertTrue( $reads( null, [], 'loggedin', [ 'subscriber' ] ) );
        $this->assertFalse( $reads( null, [], 'loggedin', [ 'editor' ] ) );

        wp_set_current_user( 0 );
        $this->assertNotSame( 'Secret', $box->content_filter( 'subscription', 'Secret' ) );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertSame( 'Secret', $box->content_filter( 'subscription', 'Secret' ) );
    }
}
