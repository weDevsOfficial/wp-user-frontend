<?php
/**
 * The Pro registration / profile REST routes (wpuf/v1/registration): schema,
 * register, profile update, username check, gates and hooks. Runs only with
 * Pro loaded (WPUF_TESTS_WITH_PRO=1).
 *
 * @package WP_User_Frontend
 */

class RegistrationRestTest extends WP_UnitTestCase {

    private $server;

    public function set_up() {
        parent::set_up();

        // A browser sends its page's origin; auto-login after registration needs it (same-origin check).
        $_SERVER['HTTP_ORIGIN'] = home_url();

        if ( ! class_exists( 'WP_User_Frontend_Pro' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        $this->server   = $wp_rest_server;

        do_action( 'rest_api_init' );

        // One rate-limit actor per test, and no Set-Cookie headers from the auto-login.
        $_SERVER['REMOTE_ADDR'] = '10.9.' . wp_rand( 0, 255 ) . '.' . wp_rand( 1, 254 );
        add_filter( 'send_auth_cookies', '__return_false' );
        update_option( 'users_can_register', 1 );
        wp_set_current_user( 0 );
    }

    public function tear_down() {
        unset( $_SERVER['HTTP_ORIGIN'] );
        parent::tear_down();
    }

    private function form( array $settings = [] ) {
        $form_id = wpuf_create_sample_form( 'React Registration', 'wpuf_profile' );

        if ( $settings ) {
            update_post_meta( $form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $form_id ), $settings ) );
        }

        return $form_id;
    }

    private function request( $method, $path, array $params = [] ) {
        $request = new WP_REST_Request( $method, $path );

        if ( in_array( $method, [ 'POST', 'PUT' ], true ) ) {
            $request->set_body_params( $params );
        } else {
            foreach ( $params as $key => $value ) {
                $request->set_param( $key, $value );
            }
        }

        return rest_do_request( $request );
    }

    private function registration( array $extra = [] ) {
        return array_merge(
            [
                'user_email' => 'react-' . wp_rand() . '@example.com',
                'pass1'      => 'Str0ng-Pass!',
                'pass2'      => 'Str0ng-Pass!',
                'page_id'    => 0,
                'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ),
            ],
            $extra
        );
    }

    public function test_registration_schema_for_a_visitor() {
        $form_id  = $this->form();
        $response = $this->request( 'GET', '/wpuf/v1/registration/' . $form_id . '/schema' );

        $this->assertSame( 200, $response->get_status() );

        $data = $response->get_data();

        $this->assertSame( 'profile', $data['form_type'] );
        $this->assertSame( 'registration', $data['mode'] );
        $this->assertTrue( $data['state']['open'] );
        $this->assertSame( [ 'user_email', 'password' ], wp_list_pluck( $data['fields'], 'name' ) );
        $this->assertSame( 'yes', $data['fields'][1]['repeat_pass'] );
        $this->assertSame( 'Register', $data['layout']['submit_text'] );
        $this->assertNotEmpty( $data['links']['login'] );
        $this->assertSame( 1, wp_verify_nonce( $data['nonces']['submit'], 'wpuf_form_add' ) );
        $this->assertSame( [], $data['extra_fields'] );
    }

    public function test_registration_schema_is_closed_when_the_site_disables_registration() {
        update_option( 'users_can_register', 0 );
        $form_id  = $this->form();
        $response = $this->request( 'GET', '/wpuf/v1/registration/' . $form_id . '/schema' );

        $this->assertSame( 403, $response->get_status() );
    }

    public function test_registration_schema_for_a_post_form_is_not_found() {
        $post_form = wpuf_create_sample_form( 'Post Form', 'wpuf_forms' );
        $response  = $this->request( 'GET', '/wpuf/v1/registration/' . $post_form . '/schema' );

        $this->assertSame( 404, $response->get_status() );
    }

    public function test_registration_schema_tells_a_logged_in_user() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id  = $this->form();
        $response = $this->request( 'GET', '/wpuf/v1/registration/' . $form_id . '/schema' );

        $this->assertSame( 200, $response->get_status() );
        $this->assertFalse( $response->get_data()['state']['open'] );
        $this->assertSame( 'logged_in', $response->get_data()['state']['reason'] );
    }

    public function test_register_creates_the_user_and_fires_the_hooks() {
        $form_id = $this->form( [ 'wpuf_user_status' => 'approved' ] );
        $fired   = [];

        add_action(
            'wpuf_after_register',
            function ( $user_id, $hook_form_id ) use ( &$fired ) {
                $fired[] = [ $user_id, $hook_form_id ];
            },
            10,
            2
        );

        $input    = $this->registration();
        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $data = $response->get_data();
        $user = get_user_by( 'email', $input['user_email'] );

        $this->assertTrue( $data['success'] );
        $this->assertInstanceOf( 'WP_User', $user );
        $this->assertSame( $user->ID, $data['post_id'] );
        $this->assertTrue( $data['show_message'], 'reg_redirect_to = same shows the message in place' );
        $this->assertSame( 'Registration successful', $data['message'] );
        $this->assertContains( 'subscriber', $user->roles );
        $this->assertTrue( wp_check_password( 'Str0ng-Pass!', $user->user_pass, $user->ID ) );
        $this->assertSame( [ [ $user->ID, $form_id ] ], $fired );
        $this->assertSame( $user->ID, get_current_user_id(), 'the auto-login after registration' );
    }

    public function test_register_follows_the_redirect_setting() {
        $page    = self::factory()->post->create( [ 'post_type' => 'page' ] );
        $form_id = $this->form( [ 'reg_redirect_to' => 'page', 'reg_page_id' => $page ] );

        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $this->registration() );

        $this->assertSame( 200, $response->get_status() );
        $this->assertFalse( $response->get_data()['show_message'] );
        $this->assertSame( get_permalink( $page ), $response->get_data()['redirect_to'] );
    }

    public function test_register_rejects_a_password_mismatch_without_creating_a_user() {
        $form_id = $this->form();
        $input   = $this->registration( [ 'pass2' => 'other' ] );

        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

        $this->assertSame( 'wpuf_submit_rejected', $response->as_error()->get_error_code() );
        $this->assertSame( 'The two passwords do not match.', $response->as_error()->get_error_message() );
        $this->assertFalse( get_user_by( 'email', $input['user_email'] ) );
    }

    public function test_register_needs_the_repeat_password_when_the_form_has_one() {
        $form_id = $this->form();
        $input   = $this->registration();

        unset( $input['pass2'] );

        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

        $this->assertSame( 'wpuf_submit_rejected', $response->as_error()->get_error_code() );
        $this->assertMatchesRegularExpression( '/^.+ is required\.$/u', $response->as_error()->get_error_message() );
        $this->assertFalse( get_user_by( 'email', $input['user_email'] ) );
    }

    public function test_register_counts_the_password_length_in_characters() {
        $form_id = $this->form();
        $fields  = wpuf_get_form_fields( $form_id );

        foreach ( $fields as $field ) {
            if ( 'password' === $field['template'] ) {
                $field['min_length'] = '6';
                wp_update_post( [ 'ID' => $field['id'], 'post_content' => maybe_serialize( $field ) ] );
            }
        }

        // Five letters, fifteen bytes: strlen() let it through.
        $input    = $this->registration( [ 'pass1' => 'ছবিটা', 'pass2' => 'ছবিটা' ] );
        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

        $this->assertSame( 'wpuf_submit_rejected', $response->as_error()->get_error_code() );
        $this->assertMatchesRegularExpression( '/must be at least 6 characters long\.$/', $response->as_error()->get_error_message() );
    }

    public function test_register_refuses_an_empty_or_list_password() {
        $form_id = $this->form();

        foreach ( [ [ 'pass1' => '', 'pass2' => '' ], [ 'pass1' => [ 'x' ], 'pass2' => [ 'x' ] ] ] as $pass ) {
            $input    = $this->registration( $pass );
            $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

            $this->assertSame( 400, $response->get_status(), wp_json_encode( $pass ) );
            $this->assertFalse( email_exists( $input['user_email'] ) );
        }
    }

    public function test_register_rejects_a_taken_email() {
        $form_id = $this->form();
        $taken   = get_userdata( self::factory()->user->create() )->user_email;

        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $this->registration( [ 'user_email' => $taken ] ) );

        $this->assertSame( 'wpuf_submit_rejected', $response->as_error()->get_error_code() );
        $this->assertSame( 'E-mail address already exists.', $response->as_error()->get_error_message() );
    }

    public function test_register_needs_the_form_nonce() {
        $form_id = $this->form();
        $input   = $this->registration( [ 'wpuf_nonce' => 'stale' ] );

        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

        $this->assertSame( 403, $response->get_status() );
        $this->assertSame( 'wpuf_submit_expired', $response->as_error()->get_error_code() );
        $this->assertFalse( get_user_by( 'email', $input['user_email'] ) );
    }

    public function test_register_refuses_a_logged_in_user() {
        wp_set_current_user( self::factory()->user->create() );
        $form_id = $this->form();

        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $this->registration() );

        $this->assertSame( 403, $response->get_status() );
    }

    public function test_profile_schema_needs_a_login() {
        $form_id  = $this->form();
        $response = $this->request( 'GET', '/wpuf/v1/registration/' . $form_id . '/profile' );

        $this->assertSame( 401, $response->get_status() );
    }

    public function test_profile_schema_carries_the_user_values() {
        $user_id = self::factory()->user->create( [ 'role' => 'subscriber', 'user_email' => 'me@example.com' ] );
        wp_set_current_user( $user_id );
        $form_id  = $this->form();
        $response = $this->request( 'GET', '/wpuf/v1/registration/' . $form_id . '/profile' );

        $this->assertSame( 200, $response->get_status() );

        $data = $response->get_data();

        $this->assertSame( 'profile', $data['mode'] );
        $this->assertSame( $user_id, $data['user_id'] );
        $this->assertTrue( $data['state']['open'] );
        $this->assertSame( 'me@example.com', $data['fields'][0]['value'] );
        $this->assertSame( 'Update Profile', $data['layout']['update_text'] );
    }

    public function test_profile_update_changes_the_user_and_fires_the_hook() {
        $user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user_id );
        $form_id = $this->form( [ 'profile_redirect_to' => 'same', 'update_message' => 'Saved.' ] );
        $fired   = [];

        add_action(
            'wpuf_update_profile',
            function ( $hook_user_id, $hook_form_id ) use ( &$fired ) {
                $fired[] = [ $hook_user_id, $hook_form_id ];
            },
            10,
            2
        );

        $response = $this->request(
            'PUT', '/wpuf/v1/registration/' . $form_id . '/profile', [
                'user_email' => 'changed@example.com',
                'pass1'      => '',
                'pass2'      => '',
                'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ),
            ]
        );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertTrue( $response->get_data()['show_message'] );
        $this->assertSame( 'Saved.', $response->get_data()['message'] );
        $this->assertSame( 'changed@example.com', get_userdata( $user_id )->user_email );
        $this->assertSame( [ [ $user_id, $form_id ] ], $fired );
    }

    public function test_profile_update_runs_the_form_checks() {
        $user_id = self::factory()->user->create( [ 'role' => 'subscriber', 'user_email' => 'kept@example.com' ] );
        wp_set_current_user( $user_id );
        $form_id = $this->form();

        foreach ( [ '', 'not-an-email', [ 'a@example.com' ] ] as $email ) {
            $response = $this->request(
                'PUT', '/wpuf/v1/registration/' . $form_id . '/profile', [
                    'user_email' => $email,
                    'pass1'      => '',
                    'pass2'      => '',
                    'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ),
                ]
            );

            $this->assertSame( 400, $response->get_status(), wp_json_encode( $email ) );
        }

        $this->assertSame( 'kept@example.com', get_userdata( $user_id )->user_email );
    }

    public function test_a_failed_profile_update_writes_no_meta() {
        $user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user_id );
        $form_id = $this->form();
        $this->add_field( $form_id, [ 'input_type' => 'url', 'template' => 'user_url', 'label' => 'Website', 'name' => 'user_url', 'is_meta' => 'no', 'required' => 'no' ], 3 );
        $this->add_field( $form_id, [ 'input_type' => 'text', 'template' => 'text_field', 'label' => 'City', 'name' => 'zz_city', 'required' => 'no' ], 4 );

        // WordPress refuses a website over 100 characters with a WP_Error.
        $response = $this->request(
            'PUT', '/wpuf/v1/registration/' . $form_id . '/profile', [
                'user_email' => get_userdata( $user_id )->user_email,
                'user_url'   => 'https://example.com/' . str_repeat( 'a', 120 ),
                'zz_city'    => 'Dhaka',
                'pass1'      => '',
                'pass2'      => '',
                'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ),
            ]
        );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( '', get_user_meta( $user_id, 'zz_city', true ) );
        $this->assertSame( '', get_user_meta( 1, 'zz_city', true ) );
    }

    public function test_profile_update_needs_a_login() {
        $form_id  = $this->form();
        $response = $this->request(
            'PUT', '/wpuf/v1/registration/' . $form_id . '/profile', [
                'user_email' => 'changed@example.com',
                'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ),
            ]
        );

        $this->assertSame( 401, $response->get_status() );
    }

    public function test_username_check_answers_only_availability() {
        $taken = get_userdata( self::factory()->user->create( [ 'user_login' => 'takenuser' ] ) );

        $this->assertFalse( $this->request( 'GET', '/wpuf/v1/registration/username-check', [ 'value' => 'takenuser' ] )->get_data()['available'] );
        $this->assertFalse( $this->request( 'GET', '/wpuf/v1/registration/username-check', [ 'value' => $taken->user_email ] )->get_data()['available'] );
        $this->assertTrue( $this->request( 'GET', '/wpuf/v1/registration/username-check', [ 'value' => 'freshuser' ] )->get_data()['available'] );
        $this->assertSame( [ 'available' => true ], $this->request( 'GET', '/wpuf/v1/registration/username-check', [ 'value' => 'fresh@example.com' ] )->get_data() );
        $this->assertSame( [ 'available' => false ], $this->request( 'GET', '/wpuf/v1/registration/username-check', [ 'value' => 'takenuser' ] )->get_data(), 'taken: no reason' );
        $this->assertSame( [ 'available' => false, 'reason' => 'invalid' ], $this->request( 'GET', '/wpuf/v1/registration/username-check', [ 'value' => 'ux reg!!' ] )->get_data(), 'invalid characters say so' );

        wp_set_current_user( $taken->ID );
        $this->assertSame( 400, $this->request( 'GET', '/wpuf/v1/registration/username-check', [ 'value' => 'freshuser' ] )->get_status(), 'visitors only' );
        wp_set_current_user( 0 );

        // Another address: nothing is counted for it yet.
        $address = function () { return '203.0.113.9'; };
        add_filter( 'wpuf_rate_limit_client_address', $address );
        add_filter( 'wpuf_rate_limit', function () { return 1; } );
        $controller = wpuf()->platform()->get( \WeDevs\Wpuf\Pro\Platform\Frontend\RegistrationController::class );
        $controller->can_check( new WP_REST_Request() );
        $this->assertSame( 200, $this->request( 'GET', '/wpuf/v1/registration/username-check', [ 'value' => 'one' ] )->get_status(), 'asking for permission does not count' );
        $this->assertSame( 429, $this->request( 'GET', '/wpuf/v1/registration/username-check', [ 'value' => 'two' ] )->get_status(), 'rate limited' );
        remove_all_filters( 'wpuf_rate_limit' );
        remove_filter( 'wpuf_rate_limit_client_address', $address );
    }

    private function add_field( $form_id, array $field, $order ) {
        wpuf_insert_form_field(
            $form_id,
            array_merge(
                [
                    'is_meta'   => 'yes',
                    'required'  => 'yes',
                    'help'      => '',
                    'css'       => '',
                    'wpuf_cond' => null,
                ],
                $field
            ),
            null,
            $order
        );
    }

    private function form_with_required_profile_fields() {
        $form_id = $this->form();

        $this->add_field( $form_id, [ 'input_type' => 'textarea', 'template' => 'user_bio', 'label' => 'Biography', 'name' => 'description', 'is_meta' => 'no' ], 3 );
        $this->add_field( $form_id, [ 'input_type' => 'image_upload', 'template' => 'avatar', 'label' => 'Avatar', 'name' => 'avatar', 'is_meta' => 'no', 'count' => '1' ], 4 );

        return $form_id;
    }

    public function test_register_refuses_empty_required_fields_on_the_rest_route() {
        $form_id = $this->form_with_required_profile_fields();
        $input   = $this->registration();

        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

        $this->assertSame( 'wpuf_submit_rejected', $response->as_error()->get_error_code() );
        $this->assertSame( 'Biography is required.', $response->as_error()->get_error_message() );
        $this->assertFalse( get_user_by( 'email', $input['user_email'] ) );

        $input    = $this->registration( [ 'description' => 'About me' ] );
        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

        $this->assertSame( 'Avatar is required.', $response->as_error()->get_error_message() );
        $this->assertFalse( get_user_by( 'email', $input['user_email'] ) );
    }

    public function test_register_skips_a_required_field_hidden_by_conditional_logic() {
        $form_id = $this->form();
        $this->add_field(
            $form_id,
            [
                'input_type' => 'text',
                'template'   => 'text_field',
                'label'      => 'Company',
                'name'       => 'company',
                'wpuf_cond'  => [ 'condition_status' => 'yes' ],
            ],
            3
        );

        $input    = $this->registration();
        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertInstanceOf( 'WP_User', get_user_by( 'email', $input['user_email'] ) );
    }

    /**
     * The classic UI's handler (Pro Legacy\Frontend\Profile_Form) run as admin-ajax runs it.
     */
    private function classic_register( $form_id, array $input ) {
        $form = new \WeDevs\Wpuf\Pro\Legacy\Frontend\Profile_Form();

        $input['form_id']  = $form_id;
        $input['action']   = 'wpuf_submit_register';
        $input['_wpnonce'] = $input['wpuf_nonce'];

        return \WeDevs\Wpuf\Platform\Http\Submission_Context::run(
            $input,
            function () use ( $form ) {
                return $form->user_register();
            }
        );
    }

    public function test_classic_register_refuses_empty_required_fields() {
        $form_id = $this->form_with_required_profile_fields();
        $input   = $this->registration();

        $result = $this->classic_register( $form_id, $input );

        $this->assertWPError( $result );
        $this->assertSame( 'Biography is required.', $result->get_error_message() );
        $this->assertFalse( get_user_by( 'email', $input['user_email'] ) );
    }

    private function enable_turnstile() {
        update_option(
            'wpuf_general',
            array_merge(
                (array) get_option( 'wpuf_general', [] ),
                [
                    'enable_turnstile'     => 'on',
                    'turnstile_site_key'   => 'site-key',
                    'turnstile_secret_key' => 'secret-key',
                ]
            )
        );
    }

    private function form_with_turnstile() {
        $form_id = $this->form();
        $this->add_field( $form_id, [ 'input_type' => 'cloudflare_turnstile', 'template' => 'cloudflare_turnstile', 'label' => 'Turnstile', 'name' => 'cloudflare_turnstile', 'required' => 'no' ], 3 );
        $this->enable_turnstile();

        return $form_id;
    }

    public function test_register_without_a_turnstile_token_is_refused_on_the_rest_route() {
        $form_id = $this->form_with_turnstile();
        $input   = $this->registration();

        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $input );

        $this->assertSame( 'Cloudflare Turnstile verification failed. Please complete the challenge.', $response->as_error()->get_error_message() );
        $this->assertFalse( get_user_by( 'email', $input['user_email'] ) );
    }

    public function test_classic_register_without_a_turnstile_token_is_refused() {
        $form_id = $this->form_with_turnstile();
        $input   = $this->registration();

        $result = $this->classic_register( $form_id, $input );

        $this->assertWPError( $result );
        $this->assertSame( 'Cloudflare Turnstile verification failed. Please complete the challenge.', $result->get_error_message() );
        $this->assertFalse( get_user_by( 'email', $input['user_email'] ) );
    }

    public function test_profile_update_never_writes_a_reserved_meta_key() {
        $user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user_id );
        $form_id = $this->form( [ 'profile_redirect_to' => 'same' ] );

        // A field named after the role key (an address keeps an array value), as an editor's AI form could carry.
        $this->add_field(
            $form_id,
            [
                'template'   => 'address_field',
                'input_type' => 'address',
                'name'       => 'wp_capabilities',
                'label'      => 'Address',
                'required'   => 'no',
                'address'    => [ 'street_address' => [ 'checked' => 'checked', 'type' => 'text', 'required' => '', 'label' => 'Street', 'value' => '', 'placeholder' => '' ] ],
            ],
            50
        );
        $this->add_field( $form_id, [ 'template' => 'text_field', 'input_type' => 'text', 'name' => '_wpuf_subscription_pack', 'label' => 'Pack', 'required' => 'no' ], 51 );

        $response = $this->request(
            'PUT', '/wpuf/v1/registration/' . $form_id . '/profile', [
                'user_email'              => 'reserved-' . wp_rand() . '@example.com',
                'pass1'                   => '',
                'pass2'                   => '',
                'wp_capabilities'         => [ 'administrator' => '1' ],
                '_wpuf_subscription_pack' => 'forged',
                'wpuf_nonce'              => wp_create_nonce( 'wpuf_form_add' ),
            ]
        );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        clean_user_cache( $user_id );
        $this->assertSame( [ 'subscriber' ], get_userdata( $user_id )->roles );
        $this->assertFalse( user_can( $user_id, 'manage_options' ) );
        $this->assertSame( '', get_user_meta( $user_id, '_wpuf_subscription_pack', true ) );
    }

    public function test_profile_update_refuses_a_post_form() {
        $user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user_id );
        $post_form = wpuf_create_sample_form( 'Post Form', 'wpuf_forms' );

        $response = $this->request(
            'PUT', '/wpuf/v1/registration/' . $post_form . '/profile', [
                'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ),
            ]
        );

        $this->assertGreaterThanOrEqual( 400, $response->get_status() );
    }

    public function test_register_takes_the_display_name_only_from_its_field() {
        $form_id  = $this->form();
        $email    = 'dn-' . wp_rand() . '@example.com';
        $response = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $this->registration( [ 'user_email' => $email, 'display_name' => 'Site Admin' ] ) );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertNotSame( 'Site Admin', get_user_by( 'email', $email )->display_name );
    }

    public function test_register_is_rate_limited_per_address() {
        add_filter(
            'wpuf_rate_limit',
            function ( $limit, $key ) {
                return 'guest_register' === $key ? 1 : $limit;
            },
            10,
            2
        );
        $form_id = $this->form();

        $first = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $this->registration() );
        wp_set_current_user( 0 ); // The sign-up logged the visitor in.
        $second = $this->request( 'POST', '/wpuf/v1/registration/' . $form_id . '/submissions', $this->registration() );

        $this->assertSame( 200, $first->get_status(), wp_json_encode( $first->get_data() ) );
        $this->assertSame( 429, $second->get_status() );
    }
}
