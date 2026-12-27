<?php
/**
 * The upload REST routes and the rate limiter behind the guest routes.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\REST\Rate_Limit;

class UploadsRestTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();

        do_action( 'rest_api_init' );
    }

    private function request( $method, $path, array $params = [] ) {
        $request = new WP_REST_Request( $method, $path );

        foreach ( $params as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return rest_do_request( $request );
    }

    public function test_upload_needs_the_upload_nonce_and_a_form_the_visitor_may_use() {
        $form_id = wpuf_create_sample_form( 'Upload Form', 'wpuf_forms' );

        wp_set_current_user( 0 );
        $this->assertSame( 403, $this->request( 'POST', '/wpuf/v1/uploads', [ 'form_id' => $form_id, 'wpuf_nonce' => 'nope' ] )->get_status() );
        $this->assertSame( 401, $this->request( 'POST', '/wpuf/v1/uploads', [ 'form_id' => $form_id, 'wpuf_nonce' => wp_create_nonce( 'wpuf-upload-nonce' ) ] )->get_status(), 'a login-only form refuses visitors' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $response = $this->request( 'POST', '/wpuf/v1/uploads', [ 'form_id' => $form_id, 'wpuf_nonce' => wp_create_nonce( 'wpuf-upload-nonce' ) ] );

        $this->assertSame( 400, $response->get_status(), 'allowed, but no file in the request' );
        $this->assertSame( 'wpuf_upload_no_file', $response->get_data()['code'] );
    }

    /**
     * Files are uploaded only to a published form: a signed-in user is refused
     * for a draft form or a post that is no form.
     */
    public function test_a_signed_in_user_cannot_upload_to_a_draft_form_or_a_post_that_is_no_form() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id = wpuf_create_sample_form( 'Upload Form', 'wpuf_forms' );
        $nonce   = wp_create_nonce( 'wpuf-upload-nonce' );

        wp_update_post(
            [
                'ID'          => $form_id,
                'post_status' => 'draft',
            ]
        );

        $this->assertSame( 403, $this->request( 'POST', '/wpuf/v1/uploads', [ 'form_id' => $form_id, 'wpuf_nonce' => $nonce ] )->get_status(), 'draft form' );
        $this->assertSame( 403, $this->request( 'POST', '/wpuf/v1/uploads', [ 'form_id' => self::factory()->post->create(), 'wpuf_nonce' => $nonce ] )->get_status(), 'not a form' );
    }

    public function test_delete_needs_ownership() {
        $owner = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $other = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $file  = DIR_TESTDATA . '/images/canola.jpg';

        wp_set_current_user( $owner );
        $attachment = self::factory()->attachment->create_upload_object( $file );
        wp_update_post(
            [
                'ID'          => $attachment,
                'post_author' => $owner,
            ]
        );

        wp_set_current_user( 0 );
        $this->assertSame( 401, $this->request( 'DELETE', '/wpuf/v1/uploads/' . $attachment )->get_status() );

        wp_set_current_user( $other );
        $this->assertSame( 403, $this->request( 'DELETE', '/wpuf/v1/uploads/' . $attachment )->get_status() );
        $this->assertNotNull( get_post( $attachment ) );

        wp_set_current_user( $owner );
        $this->assertSame( 200, $this->request( 'DELETE', '/wpuf/v1/uploads/' . $attachment )->get_status() );
        $this->assertNull( get_post( $attachment ) );
        $this->assertSame( 404, $this->request( 'DELETE', '/wpuf/v1/uploads/' . $attachment )->get_status() );
    }

    public function test_rate_limit_counts_hits_per_key_inside_the_window() {
        wp_set_current_user( 0 );
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $limiter                = new Rate_Limit();

        $this->assertTrue( $limiter->allow( 'probe', 2, 60 ) );
        $this->assertTrue( $limiter->allow( 'probe', 2, 60 ) );
        $this->assertFalse( $limiter->allow( 'probe', 2, 60 ), 'third hit inside the window is refused' );
        $this->assertTrue( $limiter->allow( 'other', 2, 60 ), 'keys are independent' );

        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $this->assertTrue( $limiter->allow( 'probe', 2, 60 ), 'another client has its own window' );

        add_filter( 'wpuf_rate_limit', '__return_zero' );
        $this->assertTrue( $limiter->allow( 'probe', 2, 60 ), 'a zero limit disables the check' );
        remove_filter( 'wpuf_rate_limit', '__return_zero' );

        wp_set_current_user( self::factory()->user->create() );
        $this->assertSame( 'user:' . get_current_user_id(), $limiter->actor() );
    }

    public function test_guests_are_limited_per_address_and_signed_in_users_are_not() {
        $limiter = new Rate_Limit();

        wp_set_current_user( 0 );
        $_SERVER['REMOTE_ADDR'] = '203.0.113.21';

        for ( $i = 0; $i < 5; $i++ ) {
            $this->assertTrue( $limiter->allow_guest( 'submit' ) );
        }

        $this->assertFalse( $limiter->allow_guest( 'submit' ), 'the sixth submission in a minute is refused' );
        $this->assertTrue( $limiter->allow_guest( 'upload' ), 'uploads have their own count' );
        $this->assertTrue( $limiter->allow_guest( 'unknown' ), 'only known actions are limited' );

        $_SERVER['REMOTE_ADDR'] = '203.0.113.22';
        $this->assertTrue( $limiter->allow_guest( 'submit' ), 'another address has its own count' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

        for ( $i = 0; $i < 10; $i++ ) {
            $this->assertTrue( $limiter->allow_guest( 'submit' ), 'signed-in users are not limited' );
        }
    }

    public function test_guest_submission_route_answers_429_once_the_limit_is_reached() {
        $form_id = self::factory()->post->create(
            [
                'post_type'   => 'wpuf_forms',
                'post_status' => 'publish',
            ]
        );
        update_post_meta( $form_id, 'wpuf_form_settings', [ 'post_permission' => 'guest_post', 'guest_post' => 'true' ] );

        wp_set_current_user( 0 );
        $_SERVER['REMOTE_ADDR'] = '203.0.113.23';

        $statuses = [];

        for ( $i = 0; $i < 8; $i++ ) {
            $this->assertNotSame( 429, $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', [ 'post_title' => 'zz' ] )->get_status(), 'a post without the form nonce is not counted' );
        }

        $nonce = wp_create_nonce( 'wpuf_form_add' );

        for ( $i = 0; $i < 6; $i++ ) {
            $statuses[] = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', [ 'post_title' => 'zz', 'wpuf_nonce' => $nonce ] )->get_status();
        }

        $this->assertNotContains( 429, array_slice( $statuses, 0, 5 ), 'five attempts are handled normally' );
        $this->assertSame( 429, $statuses[5] );
    }

    public function test_guest_upload_route_answers_429_once_the_limit_is_reached() {
        $form_id = self::factory()->post->create(
            [
                'post_type'   => 'wpuf_forms',
                'post_status' => 'publish',
            ]
        );
        update_post_meta( $form_id, 'wpuf_form_settings', [ 'post_permission' => 'guest_post', 'guest_post' => 'true' ] );
        $this->upload_field( $form_id, [ 'input_type' => 'image_upload', 'template' => 'image_upload', 'name' => 'photo' ] );

        $one = function ( $limit, $key ) {
            return 'guest_upload' === $key ? 1 : $limit;
        };
        add_filter( 'wpuf_rate_limit', $one, 10, 2 );

        wp_set_current_user( 0 );
        $_SERVER['REMOTE_ADDR'] = '203.0.113.24';

        $statuses = [];

        for ( $i = 0; $i < 2; $i++ ) {
            $request = new WP_REST_Request( 'POST', '/wpuf/v1/uploads' );
            $request->set_param( 'form_id', $form_id );
            $request->set_param( 'type', 'photo' );
            $request->set_param( 'wpuf_nonce', wp_create_nonce( 'wpuf-upload-nonce' ) );
            $request->set_file_params( [ 'wpuf_file' => [ 'name' => 'a.png', 'type' => 'image/png', 'tmp_name' => '/nonexistent', 'error' => 0, 'size' => 10 ] ] );
            $statuses[] = rest_do_request( $request )->get_status();
        }

        remove_filter( 'wpuf_rate_limit', $one, 10 );

        $this->assertNotSame( 429, $statuses[0] );
        $this->assertSame( 429, $statuses[1] );
    }

    private function upload_field( $form_id, array $field ) {
        wp_insert_post(
            [
                'post_type'    => 'wpuf_input',
                'post_parent'  => $form_id,
                'post_status'  => 'publish',
                'post_content' => maybe_serialize( $field ),
            ]
        );
    }

    public function test_the_server_enforces_the_field_size_and_file_types() {
        $service = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Forms\Upload_Service::class );
        $form_id = self::factory()->post->create( [ 'post_type' => 'wpuf_forms' ] );

        $this->upload_field( $form_id, [ 'input_type' => 'file_upload', 'template' => 'file_upload', 'name' => 'logo', 'max_size' => '50', 'extension' => [ 'images' ] ] );
        $this->upload_field( $form_id, [ 'input_type' => 'image_upload', 'template' => 'image_upload', 'name' => 'photo', 'max_size' => '0' ] );
        $this->upload_field( $form_id, [ 'input_type' => 'file_upload', 'template' => 'file_upload', 'name' => 'any', 'max_size' => '', 'extension' => [] ] );

        $big = $service->check_field_limits( [ 'name' => 'a.png', 'size' => 60 * 1024 ], $form_id, 'logo' );
        $this->assertWPError( $big );
        $this->assertSame( 'wpuf_upload_too_big', $big->get_error_code() );

        $pdf = $service->check_field_limits( [ 'name' => 'a.pdf', 'size' => 10 ], $form_id, 'logo' );
        $this->assertSame( 'wpuf_upload_bad_type', $pdf->get_error_code() );

        $this->assertTrue( $service->check_field_limits( [ 'name' => 'a.PNG', 'size' => 50 * 1024 ], $form_id, 'logo' ), 'at the limit, extension case-insensitive' );
        $this->assertSame( 'wpuf_upload_bad_type', $service->check_field_limits( [ 'name' => 'a.pdf', 'size' => 10 ], $form_id, 'photo' )->get_error_code(), 'image fields take images only' );
        $this->assertTrue( $service->check_field_limits( [ 'name' => 'a.zip', 'size' => 99999999 ], $form_id, 'any' ), 'no limits set: WordPress rules only' );
    }

    /**
     * A role based form takes files from its roles, from editors, and from a member whose own post it made.
     */
    public function test_a_role_based_form_takes_files_only_from_who_may_use_it() {
        $form_id = wpuf_create_sample_form( 'Upload Form', 'wpuf_forms' );
        update_post_meta( $form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $form_id ), [ 'post_permission' => 'role_base', 'roles' => [ 'contributor' ] ] ) );
        $uploads = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Forms\Upload_Service::class );

        foreach ( [ 'subscriber' => false, 'contributor' => true, 'editor' => true ] as $role => $allowed ) {
            wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
            $this->assertSame( $allowed, $uploads->can_upload( $form_id ), $role );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $post = self::factory()->post->create( [ 'post_author' => get_current_user_id(), 'post_status' => 'pending' ] );
        update_post_meta( $post, '_wpuf_form_id', $form_id );
        $this->assertTrue( $uploads->can_upload( $form_id ), 'editing an own post of this form' );
    }
}
