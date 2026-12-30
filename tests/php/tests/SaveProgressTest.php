<?php
/**
 * Save progress of half-filled forms (wpuf-pro#2057): who sees what, what is
 * stored, when it is cleared, and the REST gates.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Forms\Progress_Service;
use WeDevs\Wpuf\Platform\Stores\Stores;

class SaveProgressTest extends WP_UnitTestCase {

    private $form_id;

    /** @var Progress_Service */
    private $service;

    public function set_up() {
        parent::set_up();

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );

        update_option( 'wpuf_general', [ 'admin_ui' => 'new' ] );
        unset( $_COOKIE[ Progress_Service::COOKIE ] );

        $this->form_id = wpuf_create_sample_form( 'zz-2057 form', 'wpuf_forms' );
        $settings      = (array) get_post_meta( $this->form_id, 'wpuf_form_settings', true );
        update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( $settings, [ 'save_progress' => 'true', 'save_progress_days' => '7' ] ) );

        foreach (
            [
                [ 'text_field', 'zz_city', 'City' ],
                [ 'password', 'zz_secret', 'Secret' ],
                [ 'recaptcha', 'zz_captcha', 'Captcha' ],
                [ 'custom_hidden_field', 'zz_hidden', 'Hidden' ],
                [ 'signature_field', 'zz_sign', 'Signature' ],
                [ 'toc', 'zz_terms', 'Terms' ],
                [ 'pricing_radio', 'zz_price', 'Plan' ],
                [ 'repeat_field', 'zz_rows', 'Rows' ],
            ] as $i => $field
        ) {
            self::factory()->post->create(
                [
                    'post_type'    => 'wpuf_input',
                    'post_parent'  => $this->form_id,
                    'post_status'  => 'publish',
                    'menu_order'   => 50 + $i,
                    'post_content' => maybe_serialize(
                        [
                            'input_type' => $field[0],
                            'template'   => $field[0],
                            'name'       => $field[1],
                            'label'      => $field[2],
                            'is_meta'    => 'yes',
                        ]
                    ),
                ]
            );
        }

        $this->service = wpuf()->platform()->get( Progress_Service::class );
        wp_set_current_user( 0 );
    }

    public function tear_down() {
        unset( $_COOKIE[ Progress_Service::COOKIE ] );
        delete_option( 'wpuf_general' );
        parent::tear_down();
    }

    private function as_guest( $token ) {
        wp_set_current_user( 0 );
        $_COOKIE[ Progress_Service::COOKIE ] = $token;
    }

    private function rest( $method, array $params = [], $nonce = null ) {
        $request = new WP_REST_Request( $method, '/wpuf/v1/forms/' . $this->form_id . '/progress' );
        $params += [ 'wpuf_nonce' => null === $nonce ? wp_create_nonce( 'wpuf_progress_' . $this->form_id ) : $nonce ];

        if ( 'GET' === $method || 'DELETE' === $method ) {
            $request->set_query_params( $params );
        } else {
            $request->set_body_params( $params );
        }

        // As the server answers: the `Allow` header asks the permission callback again for every method.
        return apply_filters( 'rest_post_dispatch', rest_do_request( $request ), rest_get_server(), $request );
    }

    public function test_only_this_forms_fields_are_kept_and_secrets_never() {
        $this->as_guest( str_repeat( 'a', 32 ) );
        $this->assertTrue( $this->service->save( $this->form_id, [
            'zz_city'    => 'Dhaka <script>x</script>',
            'zz_secret'  => 'hunter2',
            'zz_captcha' => 'token',
            'zz_hidden'  => 'admin value',
            'zz_sign'    => '<svg>signature</svg>',
            'zz_terms'   => 'on',
            'zz_price'   => '99',
            'not_a_field' => 'x',
            'post_title' => 'My title',
        ], 2 ) );

        $saved = $this->service->restore( $this->form_id );
        $this->assertSame( 2, $saved['step'] );
        $this->assertSame( 'Dhaka', trim( $saved['values']['zz_city'] ), 'markup a post may not hold is dropped' );
        $this->assertSame( 'My title', $saved['values']['post_title'] );

        foreach ( [ 'zz_secret', 'zz_captcha', 'zz_hidden', 'zz_sign', 'zz_terms', 'zz_price', 'not_a_field' ] as $never ) {
            $this->assertArrayNotHasKey( $never, $saved['values'] );
        }
    }

    public function test_the_entries_of_a_repeat_field_come_back_whole() {
        $this->as_guest( str_repeat( 'f', 32 ) );
        $rows = [
            [ 'Phone' => [ 'code' => 'us', 'number' => '2015550123' ], 'ticked' => [ 'a', 'b' ], 'text' => 'One' ],
            [ 'text' => 'Two' ],
        ];
        $this->assertTrue( $this->service->save( $this->form_id, [ 'zz_rows' => $rows ] ) );
        $this->assertSame( $rows, $this->service->restore( $this->form_id )['values']['zz_rows'] );

        $rows[1]['text'] = [ [ 'deeper' => [ 'than any field' ] ] ];
        $this->assertTrue( $this->service->save( $this->form_id, [ 'zz_rows' => $rows ] ) );
        $this->assertStringNotContainsString( 'than any field', wp_json_encode( $this->service->restore( $this->form_id ) ) );
    }

    public function test_a_guest_never_sees_another_guests_or_a_users_progress() {
        $this->as_guest( str_repeat( 'a', 32 ) );
        $this->service->save( $this->form_id, [ 'zz_city' => 'Guest A' ] );

        $this->as_guest( str_repeat( 'b', 32 ) );
        $this->assertNull( $this->service->restore( $this->form_id ), 'another cookie' );

        unset( $_COOKIE[ Progress_Service::COOKIE ] );
        $this->assertNull( $this->service->restore( $this->form_id ), 'no cookie' );

        $user = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user );
        $this->assertNull( $this->service->restore( $this->form_id ), 'a user' );
        $this->service->save( $this->form_id, [ 'zz_city' => 'User' ] );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertNull( $this->service->restore( $this->form_id ), 'another user' );

        // A deleted user's entries go with them.
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user( $user );
        $this->assertSame( 0, (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'wpuf_partial' AND post_author = %d", $user ) ) );

        $this->as_guest( str_repeat( 'a', 32 ) );
        $this->assertSame( 'Guest A', $this->service->restore( $this->form_id )['values']['zz_city'] );

        // The token is never stored, only its HMAC bound to the form.
        global $wpdb;
        $this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value = %s", str_repeat( 'a', 32 ) ) ) );
    }

    public function test_sent_draft_and_registration_clear_it_and_expired_is_gone() {
        $this->as_guest( str_repeat( 'c', 32 ) );
        $this->service->save( $this->form_id, [ 'zz_city' => 'X' ] );
        do_action( 'wpuf_add_post_after_insert', 123, $this->form_id, [], [] );
        $this->assertNull( $this->service->restore( $this->form_id ) );

        $this->service->save( $this->form_id, [ 'zz_city' => 'X' ] );
        do_action( 'wpuf_draft_post_after_insert', 123, $this->form_id, [], [] );
        $this->assertNull( $this->service->restore( $this->form_id ) );

        // A registration can log the new user in before the hook: the guest entry still goes.
        $this->service->save( $this->form_id, [ 'zz_city' => 'X' ] );
        wp_set_current_user( self::factory()->user->create() );
        do_action( 'wpuf_after_register', get_current_user_id(), $this->form_id, [], [], [], [] );
        $this->as_guest( str_repeat( 'c', 32 ) );
        $this->assertNull( $this->service->restore( $this->form_id ) );

        $this->service->save( $this->form_id, [ 'zz_city' => 'Old' ] );
        $entry = Stores::partials()->for_form( $this->form_id )['items'][0];
        update_post_meta( $entry->get_id(), '_wpuf_progress_expires', time() - 10 );
        $this->assertSame( 1, Stores::partials()->delete_expired( time() ) );
        $this->assertNull( $this->service->restore( $this->form_id ) );
    }

    public function test_off_setting_classic_site_and_bad_nonce_are_refused() {
        $this->as_guest( str_repeat( 'd', 32 ) );

        // A guest may save only on a form that takes guests (the form's own rule).
        $this->assertSame( 401, $this->rest( 'PUT', [ 'values' => [ 'zz_city' => 'Y' ] ] )->get_status() );
        update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( (array) get_post_meta( $this->form_id, 'wpuf_form_settings', true ), [ 'post_permission' => 'guest_post' ] ) );

        $this->assertSame( 200, $this->rest( 'PUT', [ 'values' => [ 'zz_city' => 'Y' ] ] )->get_status() );
        $this->assertSame( 'Y', $this->rest( 'GET' )->get_data()['progress']['values']['zz_city'] );
        $this->assertSame( 403, $this->rest( 'PUT', [ 'values' => [ 'zz_city' => 'Y' ] ], 'bad' )->get_status() );

        $this->assertSame( 200, $this->rest( 'DELETE' )->get_status() );
        $this->assertNull( $this->rest( 'GET' )->get_data()['progress'] );

        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );
        $this->assertSame( 404, $this->rest( 'PUT', [ 'values' => [ 'zz_city' => 'Y' ] ] )->get_status() );

        update_option( 'wpuf_general', [ 'admin_ui' => 'new' ] );
        update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( (array) get_post_meta( $this->form_id, 'wpuf_form_settings', true ), [ 'save_progress' => 'false' ] ) );
        $this->assertSame( 404, $this->rest( 'GET' )->get_status() );
    }

    public function test_one_request_counts_once_and_reading_has_its_own_count() {
        update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( (array) get_post_meta( $this->form_id, 'wpuf_form_settings', true ), [ 'post_permission' => 'guest_post' ] ) );
        $this->as_guest( str_repeat( 'g', 32 ) );
        add_filter(
            'wpuf_rate_limit',
            function ( $limit, $key ) {
                return 'progress' === $key ? 3 : $limit;
            },
            10,
            2
        );

        foreach ( [ 'one', 'two', 'three' ] as $city ) {
            $this->assertSame( 200, $this->rest( 'PUT', [ 'values' => [ 'zz_city' => $city ] ] )->get_status(), $city );
        }

        $this->assertSame( 429, $this->rest( 'PUT', [ 'values' => [ 'zz_city' => 'four' ] ] )->get_status() );
        $this->assertSame( 200, $this->rest( 'GET' )->get_status(), 'the form still opens with what was saved' );
        $this->assertSame( 'three', $this->service->restore( $this->form_id )['values']['zz_city'] );
    }

    public function test_admin_list_needs_the_form_caps_and_shows_text() {
        $this->as_guest( str_repeat( 'e', 32 ) );
        $this->service->save( $this->form_id, [ 'zz_city' => '<b>Bold</b> city' ] );

        $list = function () {
            return rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/admin/forms/' . $this->form_id . '/partial-entries' ) );
        };

        $this->assertSame( 401, $list()->get_status() );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertSame( 403, $list()->get_status() );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $data = $list()->get_data();
        $this->assertSame( 1, $data['total'] );
        $this->assertNull( $data['items'][0]['user'] );
        $this->assertSame( [ [ 'label' => 'City', 'value' => 'Bold city' ] ], $data['items'][0]['values'] );

        // An entry of another form cannot be deleted through this form.
        $other = wpuf_create_sample_form( 'zz-2057 other', 'wpuf_forms' );
        $wrong = rest_do_request( new WP_REST_Request( 'DELETE', '/wpuf/v1/admin/forms/' . $other . '/partial-entries/' . $data['items'][0]['id'] ) );
        $this->assertSame( 404, $wrong->get_status() );

        $ok = rest_do_request( new WP_REST_Request( 'DELETE', '/wpuf/v1/admin/forms/' . $this->form_id . '/partial-entries/' . $data['items'][0]['id'] ) );
        $this->assertSame( 200, $ok->get_status() );
        $this->assertSame( 0, Stores::partials()->count_for_form( $this->form_id ) );
    }

    public function test_upload_ids_come_back_only_for_the_visitors_own_files() {
        $user = self::factory()->user->create();
        wp_set_current_user( $user );
        $mine   = self::factory()->attachment->create_object( 'zz-2057-mine.jpg', 0, [ 'post_mime_type' => 'image/jpeg', 'post_author' => $user ] );
        $theirs = self::factory()->attachment->create_object( 'zz-2057-theirs.jpg', 0, [ 'post_mime_type' => 'image/jpeg', 'post_author' => self::factory()->user->create() ] );

        self::factory()->post->create(
            [
                'post_type'    => 'wpuf_input',
                'post_parent'  => $this->form_id,
                'post_status'  => 'publish',
                'menu_order'   => 70,
                'post_content' => maybe_serialize( [ 'input_type' => 'image_upload', 'template' => 'image_upload', 'name' => 'zz_pics', 'label' => 'Pics', 'is_meta' => 'yes' ] ),
            ]
        );

        $this->service->save( $this->form_id, [ 'zz_pics' => [ $mine, $theirs, 'x' ] ] );
        $this->assertSame( [ $mine ], $this->service->restore( $this->form_id )['values']['zz_pics'] );
    }

    /**
     * The admin list filters by visitor and searches users and typed values.
     */
    public function test_admin_list_filters_and_searches() {
        $user = self::factory()->user->create( [ 'role' => 'subscriber', 'user_login' => 'zzsearchuser', 'user_email' => 'zzsearch@example.test' ] );
        $store = \WeDevs\Wpuf\Platform\Stores\Stores::partials();
        $store->save( $this->form_id, $user, '', [ 'zz_city' => 'Dhaka road' ], 0, time() + DAY_IN_SECONDS );
        $store->save( $this->form_id, 0, hash_hmac( 'sha256', 'tok|' . $this->form_id, wp_salt( 'auth' ) ), [ 'zz_city' => 'Chittagong port' ], 0, time() + DAY_IN_SECONDS );

        $all = $this->service->admin_list( $this->form_id );
        $this->assertSame( [ 'all' => 2, 'user' => 1, 'guest' => 1 ], $all['counts'] );
        $this->assertCount( 1, $this->service->admin_list( $this->form_id, 1, 20, 'guest' )['items'] );
        $this->assertNull( $this->service->admin_list( $this->form_id, 1, 20, 'guest' )['items'][0]['user'] );

        $by_value = $this->service->admin_list( $this->form_id, 1, 20, 'all', 'chittagong' );
        $this->assertSame( 1, $by_value['total'] );
        $this->assertSame( [ 'all' => 1, 'user' => 0, 'guest' => 1 ], $by_value['counts'] );
        $this->assertSame( 1, $this->service->admin_list( $this->form_id, 1, 20, 'all', 'zzsearch@' )['total'] );
        // A field name is not a value.
        $this->assertSame( 0, $this->service->admin_list( $this->form_id, 1, 20, 'all', 'zz_city' )['total'] );
    }

    /**
     * Uninstall with "delete forms" on removes the half-filled entries with the forms.
     */
    public function test_uninstall_removes_partial_entries() {
        $user = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $id   = \WeDevs\Wpuf\Platform\Stores\Stores::partials()->save( $this->form_id, $user, '', [ 'zz_city' => 'Dhaka' ], 0, time() + DAY_IN_SECONDS );
        $this->assertNotEmpty( get_post( $id ) );

        update_option( 'wpuf_uninstall', [ 'delete_forms' => 'on' ] );

        // WordPress runs uninstall.php without the plugin's hooks: no clean-up on form delete.
        remove_all_actions( 'deleted_post' );
        remove_all_actions( 'before_delete_post' );

        if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
            define( 'WP_UNINSTALL_PLUGIN', 'wp-user-frontend/wpuf.php' );
        }

        if ( class_exists( 'WPUF_Uninstaller', false ) ) {
            new WPUF_Uninstaller();
        } else {
            require WPUF_TESTS_PLUGIN_DIR . '/uninstall.php';
        }

        $this->assertNull( get_post( $id ) );
    }
}
