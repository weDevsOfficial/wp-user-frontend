<?php
/**
 * A form's schedule: closed before its start and after its end, in the browser
 * and for a request that comes from a page left open. An empty end is no end.
 *
 * @package WP_User_Frontend
 */

class FormScheduleTest extends WP_UnitTestCase {

    private $form_id;

    public function set_up() {
        parent::set_up();

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );

        $this->form_id = wpuf_create_sample_form( 'Scheduled', 'wpuf_forms' );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
    }

    public function schedules() {
        return [
            'not started'          => [ '+1 day', '+2 days', 'pending' ],
            'over'                 => [ '-2 days', '-1 day', 'expired' ],
            'open'                 => [ '-1 day', '+1 day', '' ],
            'started, no end'      => [ '-1 day', '', '' ],
            'no start, not over'   => [ '', '+1 day', '' ],
            'no start, over'       => [ '', '-1 day', 'expired' ],
            'on, without any date' => [ '', '', '' ],
        ];
    }

    private function submit() {
        $request = new WP_REST_Request( 'POST', '/wpuf/v1/forms/' . $this->form_id . '/submissions' );

        foreach ( [ 'post_title' => 'Entry', 'post_content' => 'Body', 'page_id' => 0, 'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ) ] as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return rest_do_request( $request );
    }

    /** @dataProvider schedules */
    public function test_a_submission_follows_the_schedule( $start, $end, $state ) {
        $date     = function ( $when ) {
            return '' === $when ? '' : gmdate( 'Y-m-d H:i', strtotime( $when, current_time( 'timestamp' ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
        };
        $settings = array_merge( wpuf_get_form_settings( $this->form_id ), [ 'schedule_form' => 'on', 'schedule_start' => $date( $start ), 'schedule_end' => $date( $end ), 'form_pending_message' => 'Opens soon', 'form_expired_message' => '' ] );
        update_post_meta( $this->form_id, 'wpuf_form_settings', $settings );

        $this->assertSame( $state, wpuf_form_schedule_state( $settings ) );
        $this->assertSame( '' === $state, '' === get_echo( 'wpuf_show_form_schedule_message', [ $this->form_id ] ) );

        $response = $this->submit();
        $posts    = get_posts( [ 'post_type' => 'any', 'post_status' => 'any', 'author' => get_current_user_id() ] );

        if ( '' === $state ) {
            $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
            $this->assertCount( 1, $posts );

            return;
        }

        $this->assertNotSame( 200, $response->get_status() );
        $this->assertStringContainsString( 'pending' === $state ? 'Opens soon' : 'not open for submissions', wp_json_encode( $response->get_data() ) );
        $this->assertSame( [], $posts );
    }

    public function test_a_schedule_that_is_off_closes_nothing() {
        $this->assertSame( '', wpuf_form_schedule_state( [ 'schedule_form' => 'off', 'schedule_end' => '2020-01-01' ] ) );
        $this->assertSame( '', wpuf_form_schedule_state( [] ) );
    }
}
