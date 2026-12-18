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
}
