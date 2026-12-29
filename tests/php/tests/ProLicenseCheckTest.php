<?php
/**
 * The daily license check runs in the background, and only a clear answer from
 * the license server changes the license (wpuf-pro#2100). Runs with
 * WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Admin\Update;

class ProLicenseCheckTest extends WP_UnitTestCase {

    const LICENSE = [ 'key' => 'k', 'status' => 'activate', 'expiry_days' => 9, 'title' => 'Business' ];

    /** @var array|WP_Error The license server's answer */
    private $answer;

    private $asked = 0;

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( Update::class ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        update_option( 'wpuf_license', self::LICENSE );
        add_filter(
            'pre_http_request',
            function ( $response, $args, $url ) {
                if ( false === strpos( $url, 'appsero.com' ) ) {
                    return new WP_Error( 'blocked', 'No requests in tests.' );
                }

                $this->asked += false !== strpos( $url, '/check' ) ? 1 : 0;

                return $this->answer;
            },
            10,
            3
        );
    }

    private function answers( $code, $body ) {
        $this->answer = [ 'response' => [ 'code' => $code, 'message' => '' ], 'body' => is_string( $body ) ? $body : wp_json_encode( $body ), 'headers' => [], 'cookies' => [] ];
    }

    private function valid() {
        $this->answers( 200, [ 'success' => true, 'remaining' => 4, 'activation_limit' => 5, 'expiry_days' => 365, 'title' => 'Business', 'source_identifier' => '1', 'recurring' => true ] );
    }

    /** What wp-cron.php does with the event: Pro listens there without its admin part. */
    private function daily_event() {
        do_action( Update::license_check_event() );

        return get_option( 'wpuf_license' );
    }

    /** Answers that say nothing about the license. */
    public function unclear() {
        return [
            'no connection'     => [ null, null ],
            'server error page' => [ 502, '<html>Bad gateway</html>' ],
            'server error json' => [ 500, [ 'success' => false, 'error' => 'Server error' ] ],
            'exception'         => [ 500, [ 'exception' => 'PDOException', 'message' => 'x' ] ],
            'too many requests' => [ 429, [ 'message' => 'Too Many Attempts.' ] ],
            'empty'             => [ 200, '' ],
            'not an answer'     => [ 200, '"maintenance"' ],
        ];
    }

    /** @dataProvider unclear */
    public function test_an_unclear_answer_leaves_the_license_as_it_is( $code, $body ) {
        null === $code ? $this->answer = new WP_Error( 'http_request_failed', 'timed out' ) : $this->answers( $code, $body );

        $this->assertSame( self::LICENSE, $this->daily_event() );
        $this->assertSame( 1, $this->asked );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $refresh = rest_do_request( new WP_REST_Request( 'POST', '/wpuf/v1/license/refresh' ) );

        $this->assertSame( 400, $refresh->get_status() );
        $this->assertStringContainsString( 'could not be reached', $refresh->get_data()['message'] );
        $this->assertSame( self::LICENSE, get_option( 'wpuf_license' ) );
    }

    public function test_a_clear_no_makes_the_license_inactive_and_a_renewal_active_again() {
        $this->answers( 400, [ 'success' => false, 'error' => 'License expired.' ] );
        $this->assertSame( 'deactivate', $this->daily_event()['status'] );
        $this->assertSame( 'k', get_option( 'wpuf_license' )['key'], 'the key stays for the next check' );

        $this->valid();
        $license = $this->daily_event();
        $this->assertSame( [ 'activate', 365 ], [ $license['status'], $license['expiry_days'] ] );
    }

    public function test_a_site_without_a_key_does_not_ask() {
        update_option( 'wpuf_license', [ 'key' => '', 'status' => 'deactivate' ] );
        $this->daily_event();

        $this->assertSame( 0, $this->asked );
    }

    public function test_the_check_is_scheduled_once_a_day_within_a_day() {
        wp_clear_scheduled_hook( Update::license_check_event() );
        ( new ReflectionClass( Update::class ) )->newInstanceWithoutConstructor()->init_appsero();

        $this->assertSame( 'daily', wp_get_schedule( Update::license_check_event() ) );
        $this->assertGreaterThan( time(), wp_next_scheduled( Update::license_check_event() ) );
        $this->assertLessThanOrEqual( time() + DAY_IN_SECONDS, wp_next_scheduled( Update::license_check_event() ) );
    }

    public function test_the_notice_says_that_the_license_lapsed_and_what_that_does() {
        $notice = function () {
            $update = ( new ReflectionClass( Update::class ) )->newInstanceWithoutConstructor();

            return get_echo( [ $update, 'license_enter_notice' ] );
        };

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        update_option( 'wpuf_license', [ 'key' => 'k', 'status' => 'deactivate', 'expiry_days' => 0 ] );
        $this->assertStringContainsString( 'no longer active', $notice() );
        $this->assertStringContainsString( 'All Pro modules are switched off', $notice() );
        $this->assertStringContainsString( 'page=wpuf-modules', $notice() );

        // Never activated, or deactivated by the admin.
        update_option( 'wpuf_license', [ 'key' => '', 'status' => 'deactivate' ] );
        $this->assertStringContainsString( 'Activate WPUF Pro License', $notice() );
        $this->assertStringNotContainsString( 'no longer active', $notice() );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $this->assertSame( '', $notice(), 'cannot open the license page' );
    }
}
