<?php
/**
 * The post form REST routes: schema, submit, update, draft, gates and hooks.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Admin\Forms\Form;

class FrontendFormRestTest extends WP_UnitTestCase {

    private $server;

    public function set_up() {
        parent::set_up();

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        $this->server   = $wp_rest_server;

        do_action( 'rest_api_init' );
    }

    private function form( array $settings = [] ) {
        $form_id = wpuf_create_sample_form( 'React Form', 'wpuf_forms' );

        if ( $settings ) {
            update_post_meta( $form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $form_id ), $settings ) );
        }

        return $form_id;
    }

    private function request( $method, $path, array $params = [] ) {
        $request = new WP_REST_Request( $method, $path );

        foreach ( $params as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return rest_do_request( $request );
    }

    private function submission( $form_id, array $extra = [] ) {
        return array_merge(
            [
                'post_title'   => 'Posted through REST',
                'post_content' => 'Body text',
                'page_id'      => 0,
                'wpuf_nonce'   => wp_create_nonce( 'wpuf_form_add' ),
            ],
            $extra
        );
    }

    public function test_routes_are_registered() {
        $routes = $this->server->get_routes();

        foreach ( [ 'schema', 'submissions', 'submissions/(?P<post_id>\d+)', 'drafts', 'terms', 'embed', 'states' ] as $tail ) {
            $this->assertArrayHasKey( '/wpuf/v1/forms/(?P<id>\d+)/' . $tail, $routes, $tail );
        }
    }

    public function test_schema_describes_the_form() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id  = $this->form();
        $response = $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema' );

        $this->assertSame( 200, $response->get_status() );

        $data = $response->get_data();

        $this->assertSame( $form_id, $data['id'] );
        $this->assertSame( 'create', $data['mode'] );
        $this->assertTrue( $data['state']['open'] );
        $this->assertSame( [ 'post_title', 'post_content' ], wp_list_pluck( $data['fields'], 'name' ) );
        $this->assertSame( 'post', $data['settings']['post_type'] );
        $this->assertSame( 'Submit', $data['layout']['submit_text'] );
        $this->assertSame( 'tiptap', $data['fields'][1]['editor']['engine'], 'the rich post content field gets the modern editor' );
        $this->assertTrue( $data['needs']['editor_lite'], 'an empty TipTap field needs only the small editor script' );
        $this->assertArrayNotHasKey( 'editor', $data['needs'], 'no TinyMCE for a new post' );
        $this->assertSame( 1, wp_verify_nonce( $data['nonces']['submit'], 'wpuf_form_add' ) );
        $this->assertArrayNotHasKey( 'notification', $data['settings'], 'admin-only settings stay server-side' );
    }

    public function test_schema_captures_the_printing_hooks_in_slots() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id = $this->form();
        $seen    = [];

        add_action(
            'wpuf_form_fields_top',
            function ( $form, $fields ) use ( &$seen ) {
                $seen = [ $form, $fields ];
                echo '<li class="probe-top">top</li>';
            },
            10,
            2
        );
        add_action(
            'wpuf_add_post_form_bottom',
            function ( $id, $settings ) {
                echo '<li class="probe-bottom">' . (int) $id . '</li>';
            },
            10,
            2
        );

        $data = $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema' )->get_data();

        $this->assertStringContainsString( 'probe-top', $data['slots']['fields_top'] );
        $this->assertStringContainsString( 'probe-bottom">' . $form_id, $data['slots']['form_bottom'] );
        $this->assertInstanceOf( Form::class, $seen[0], 'the hook gets the Form object, as the classic renderer passes it' );
        $this->assertSame( 'post_title', $seen[1][0]['name'] );
    }

    public function test_visitor_is_refused_on_a_login_only_form() {
        wp_set_current_user( 0 );
        $form_id = $this->form();

        $this->assertSame( 401, $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema' )->get_status() );
        $this->assertSame( 401, $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id ) )->get_status() );
    }

    public function test_closed_form_schema_has_no_fields() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id = $this->form( [ 'post_permission' => 'role_base', 'roles' => [ 'editor' ] ] );
        $ran     = false;

        add_filter(
            'wpuf_render_fields',
            function ( $fields ) use ( &$ran ) {
                $ran = true;

                return $fields;
            }
        );

        $data = $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema' )->get_data();

        $this->assertFalse( $data['state']['open'] );
        $this->assertSame( [], $data['fields'], 'a closed form shows only its message' );
        $this->assertFalse( $ran, 'its fields (and their shortcode / hook output) are not built' );
    }

    public function test_third_party_field_types_render_their_own_markup() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id = $this->form();
        // A named class: on PHP 8 an anonymous one is named after its WPUF parent.
        $field   = new Acme_Color_Field();

        $manager = wpuf()->fields;
        $prop    = new ReflectionProperty( $manager, 'fields' );
        $prop->setAccessible( true );
        $original              = (array) $manager->get_fields();
        $fields                = $original;
        $fields['acme_color']  = $field;
        $prop->setValue( $manager, $fields );

        add_filter(
            'wpuf_render_fields',
            function ( $form_fields ) {
                $form_fields[] = [ 'template' => 'acme_color', 'input_type' => 'acme_color', 'name' => 'acme_color', 'label' => 'Colour', 'is_meta' => 'yes', 'wpuf_cond' => [ 'condition_status' => 'no' ] ];

                return $form_fields;
            }
        );

        $data  = $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema' )->get_data();
        $color = wp_list_filter( $data['fields'], [ 'name' => 'acme_color' ] );
        $color = reset( $color );

        $this->assertTrue( $color['server_rendered'] );
        $this->assertStringContainsString( 'acme-color-picker', $color['html'] );

        $title = wp_list_filter( $data['fields'], [ 'name' => 'post_title' ] );
        $this->assertArrayNotHasKey( 'server_rendered', reset( $title ), 'core fields stay React' );

        $prop->setValue( $manager, $original );
    }

    public function test_visitor_reads_a_guest_form() {
        wp_set_current_user( 0 );
        $form_id = $this->form( [ 'post_permission' => 'guest_post' ] );

        $this->assertSame( 200, $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema' )->get_status() );
    }

    public function test_submit_creates_the_post_and_fires_the_hooks() {
        $user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user_id );
        $form_id = $this->form();
        $fired   = [];

        add_action(
            'wpuf_add_post_after_insert',
            function ( $post_id, $fid, $settings, $meta_vars ) use ( &$fired ) {
                $fired = [ $post_id, $fid, $settings['post_type'], $meta_vars ];
            },
            10,
            4
        );

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id ) );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $data = $response->get_data();
        $post = get_posts(
            [
                'author'      => $user_id,
                'post_status' => 'any',
                'numberposts' => 1,
            ]
        )[0];

        $this->assertTrue( $data['success'] );
        $this->assertSame( get_permalink( $post ), $data['redirect_to'], 'redirect_to = post (the sample form setting)' );
        $this->assertFalse( $data['show_message'] );
        $this->assertSame( 'Posted through REST', $post->post_title );
        $this->assertSame( 'publish', $post->post_status );
        $this->assertSame( (string) $form_id, get_post_meta( $post->ID, '_wpuf_form_id', true ) );
        $this->assertSame( $post->ID, $fired[0] );
        $this->assertSame( $form_id, $fired[1] );
        $this->assertSame( 'post', $fired[2] );
    }

    public function test_submit_same_page_answers_the_message_instead_of_a_redirect() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id = $this->form(
            [
                'redirect_to' => 'same',
                'message'     => 'Thanks a lot',
            ]
        );

        $data = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id ) )->get_data();

        $this->assertTrue( $data['show_message'] );
        $this->assertSame( 'Thanks a lot', $data['message'] );
        $this->assertFalse( $data['redirect_to'] );
    }

    public function test_submit_with_a_stale_nonce_is_refused() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id  = $this->form();
        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id, [ 'wpuf_nonce' => 'nope' ] ) );

        $this->assertSame( 403, $response->get_status() );
        $this->assertSame( 'wpuf_submit_expired', $response->get_data()['code'] );
        $this->assertSame( 0, (int) wp_count_posts()->publish );
    }

    public function test_a_validation_filter_becomes_a_rest_error_with_its_message() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form_id = $this->form();

        add_filter(
            'wpuf_add_post_validate',
            function () {
                return 'Nope, not today';
            }
        );

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id ) );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( 'wpuf_submit_rejected', $response->get_data()['code'] );
        $this->assertSame( 'Nope, not today', $response->get_data()['message'] );
        $this->assertSame( 'Nope, not today', $response->get_data()['data']['error'], 'the AJAX payload shape travels along' );
    }

    /**
     * A form takes no directory blocks, as it takes no directory shortcodes: they list members (wpuf-pro#2111).
     */
    public function test_a_submission_brings_in_no_directory_blocks() {
        $form_id = $this->form( [ 'draft_post' => 'true', 'post_status' => 'publish' ] );
        $post    = function ( $role, $path, $block ) use ( $form_id ) {
            wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
            $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . $path, $this->submission( $form_id, [ 'post_content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->' . $block ] ) );

            return get_posts( [ 'post_type' => 'any', 'post_status' => 'any', 'author' => get_current_user_id(), 'numberposts' => 1 ] )[0]->post_content;
        };
        $names   = function ( $content ) {
            return array_values( array_filter( wp_list_pluck( parse_blocks( $content ), 'blockName' ) ) );
        };

        foreach ( [ '/submissions', '/drafts' ] as $path ) {
            foreach ( [ '<!-- wp:wpuf-ud/custom-field {"metaFieldKey":"z"} /-->', '<!--  wp:wpuf-ud/directory --><p>x</p><!-- /wp:wpuf-ud/directory -->', '<!-- wp:wpuf\-ud/directory /-->', '<!-- wp:wp\uf-\\\\ud/directory /-->' ] as $block ) {
                $this->assertSame( [ 'core/paragraph' ], $names( $post( 'subscriber', $path, $block ) ), $path . ' ' . $block );
            }

            $this->assertSame( [ 'core/paragraph', 'wpuf-ud/custom-field' ], $names( $post( 'editor', $path, '<!-- wp:wpuf-ud/custom-field {"metaFieldKey":"z"} /-->' ) ), 'an editor may place it' );
        }
    }

    public function test_draft_saves_a_pending_draft() {
        $user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user_id );
        $form_id  = $this->form( [ 'draft_post' => 'true' ] );
        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id, [ 'post_title' => 'Draft one' ] ) );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $data = $response->get_data();

        $this->assertSame( 'Post Saved', $data['message'] );
        $this->assertSame( 'draft', get_post_status( $data['post_id'] ) );
        $this->assertSame( '1', get_post_meta( $data['post_id'], '_wpuf_draft_pending', true ) );
        $this->assertSame( (string) $form_id, get_post_meta( $data['post_id'], '_wpuf_form_id', true ) );
    }

    /**
     * The way to pay stays stored when payments are turned off: a draft waited for a payment nobody had set.
     */
    public function test_a_draft_waits_for_a_payment_only_while_payments_are_on() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        update_option( 'wpuf_dashboard', [ 'enable_post_edit' => 'yes', 'disable_publish_edit' => 'off', 'disable_pending_edit' => 'off' ] );

        foreach ( [ 'off' => [ '', 200, 'publish' ], 'on' => [ 'pending', 400, 'draft' ] ] as $payments => $expected ) {
            $form_id = $this->form( [ 'draft_post' => 'true', 'post_status' => 'publish', 'payment_options' => $payments, 'choose_payment_option' => 'enable_pay_per_post', 'pay_per_post_cost' => '5' ] );
            $draft   = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id ) )->get_data()['post_id'];
            $payment = get_post_meta( $draft, '_wpuf_payment_status', true );
            $submit  = $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $draft, $this->submission( $form_id ) );

            $this->assertSame( $expected, [ $payment, $submit->get_status(), get_post_status( $draft ) ], 'payments ' . $payments );
        }
    }

    /**
     * On a form that charges nothing now, a saved draft is finished like a new post: whatever the form charged
     * when the draft was saved, and whether the member's pack has run out.
     *
     * @dataProvider free_drafts
     */
    public function test_a_draft_on_a_form_that_charges_nothing_is_finished_like_a_new_post( $saved_with, $expired_pack, $stored ) {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        // Members may not edit pending posts: the default of the setting.
        update_option( 'wpuf_dashboard', [ 'enable_post_edit' => 'yes', 'disable_publish_edit' => 'off' ] );

        if ( $expired_pack ) {
            update_user_meta( $user, '_wpuf_subscription_pack', [ 'pack_id' => self::factory()->post->create( [ 'post_type' => 'wpuf_subscription' ] ), 'posts' => [ 'post' => 3 ], 'expire' => '2020-01-01', 'recurring' => 'no' ] );
        }

        $settings = [ 'draft_post' => 'true', 'post_status' => 'publish', 'edit_post_status' => 'publish', 'choose_payment_option' => 'enable_pay_per_post', 'pay_per_post_cost' => '5' ];
        $form_id  = $this->form( $settings + [ 'payment_options' => $saved_with ] );
        $draft    = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id ) )->get_data()['post_id'];
        $state    = fn() => [ get_post_status( $draft ), get_post_meta( $draft, '_wpuf_payment_status', true ) ];
        $this->assertSame( $stored, $state() );

        $submit = fn() => $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $draft, $this->submission( $form_id ) )->get_status();
        // The dashboard's "waiting for payment" line, beside an unpaid post that was submitted.
        update_post_meta( self::factory()->post->create( [ 'post_author' => $user, 'post_status' => 'pending' ] ), '_wpuf_payment_status', 'pending' );
        $platform = wpuf()->platform();
        $waiting  = function () use ( $platform ) {
            $atts = $platform->get( \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Service::class )->attributes( [] );

            return implode( '', wp_list_pluck( wp_list_filter( $platform->get( \WeDevs\Wpuf\Frontend\Dashboard\Dashboard_Overview::class )->attention( $atts ), [ 'key' => 'unpaid' ] ), 'text' ) );
        };

        if ( 'on' === $saved_with ) {
            $this->assertStringStartsWith( '2 ', $waiting() );
            $this->assertSame( 400, $submit(), 'the form still charges' );
            update_post_meta( $form_id, 'wpuf_form_settings', [ 'payment_options' => 'off' ] + get_post_meta( $form_id, 'wpuf_form_settings', true ) );
        }

        $row = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Account\Account_Service::class )->post_row( get_post( $draft ) );
        $this->assertSame( [ '', '' ], [ $row['payment_status'], $row['pay_url'] ], 'no Pay Now' );
        $this->assertStringStartsWith( '1 ', $waiting(), 'the submitted post only' );
        $this->assertSame( 200, $submit() );
        $this->assertSame( [ 'publish', '' ], $state() );

        // It is a submitted post now: a pending one is closed to its author again.
        wp_update_post( [ 'ID' => $draft, 'post_status' => 'pending' ] );
        $this->assertSame( 400, $submit() );
    }

    public function free_drafts() {
        return [
            'payments off'                         => [ 'off', false, [ 'draft', '' ] ],
            'payments off, expired pack'           => [ 'off', true, [ 'draft', '' ] ],
            'saved while the form charged'         => [ 'on', false, [ 'draft', 'pending' ] ],
            'saved while it charged, expired pack' => [ 'on', true, [ 'pending', 'pending' ] ],
        ];
    }

    /**
     * The first Submit of a saved draft is a new entry: a form unpublished in between takes it no more,
     * while a post the form already took stays editable.
     */
    public function test_an_unpublished_form_takes_no_first_submit_of_a_draft() {
        $user = self::factory()->user->create( [ 'role' => 'editor' ] );
        wp_set_current_user( $user );
        $form_id = $this->form( [ 'draft_post' => 'true', 'post_status' => 'publish', 'edit_post_status' => '_nochange' ] );
        $draft   = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id ) )->get_data()['post_id'];
        $post    = self::factory()->post->create( [ 'post_author' => $user ] );
        update_post_meta( $post, '_wpuf_form_id', $form_id );
        wp_update_post( [ 'ID' => $form_id, 'post_status' => 'draft' ] );

        $new = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id ) );
        $this->assertSame( 404, $new->get_status() );

        $path     = '/wpuf/v1/forms/' . $form_id . '/submissions/';
        $response = $this->request( 'PUT', $path . $draft, $this->submission( $form_id ) );
        $this->assertSame( 'Your selected form is no longer available.', $response->get_data()['message'] ?? '', wp_json_encode( $response->get_data() ) );
        $this->assertSame( 'draft', get_post_status( $draft ) );

        $response = $this->request( 'PUT', $path . $post, $this->submission( $form_id, [ 'post_title' => 'Changed' ] ) );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertSame( 'Changed', get_the_title( $post ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertSame( 200, $this->request( 'PUT', $path . $draft, $this->submission( $form_id ) )->get_status() );
    }

    public function test_draft_needs_a_logged_in_user() {
        wp_set_current_user( 0 );
        $form_id = $this->form( [ 'post_permission' => 'guest_post' ] );

        $this->assertSame( 401, $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id ) )->get_status() );
    }

    public function test_update_is_refused_for_another_users_post() {
        $owner = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $other = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $form  = $this->form();

        wp_set_current_user( $owner );
        $created = $this->request( 'POST', '/wpuf/v1/forms/' . $form . '/submissions', $this->submission( $form ) )->get_data();
        $post_id = (int) url_to_postid( $created['redirect_to'] );

        wp_set_current_user( $other );
        $response = $this->request( 'PUT', '/wpuf/v1/forms/' . $form . '/submissions/' . $post_id, $this->submission( $form, [ 'post_title' => 'Hijacked' ] ) );

        $this->assertGreaterThanOrEqual( 400, $response->get_status() );
        $this->assertSame( 'Posted through REST', get_post( $post_id )->post_title );
    }

    public function test_edit_schema_carries_the_values_and_the_edit_gate() {
        $owner = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $form  = $this->form();

        wp_set_current_user( $owner );
        $created = $this->request( 'POST', '/wpuf/v1/forms/' . $form . '/submissions', $this->submission( $form ) )->get_data();
        $post_id = (int) url_to_postid( $created['redirect_to'] );

        $data = $this->request( 'GET', '/wpuf/v1/forms/' . $form . '/schema', [ 'post_id' => $post_id ] )->get_data();

        $this->assertSame( 'edit', $data['mode'] );
        $this->assertSame( 'Posted through REST', $data['fields'][0]['value'] );
        $this->assertSame( $post_id, $data['post']['id'] );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

        $this->assertSame( 403, $this->request( 'GET', '/wpuf/v1/forms/' . $form . '/schema', [ 'post_id' => $post_id ] )->get_status() );
    }

    public function test_edit_schema_shows_a_title_with_entities_as_text_and_a_resave_keeps_it() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $form    = $this->form();
        $created = $this->request( 'POST', '/wpuf/v1/forms/' . $form . '/submissions', $this->submission( $form, [ 'post_title' => 'Tom & Jerry <3 "Q"' ] ) )->get_data();
        $post_id = (int) url_to_postid( $created['redirect_to'] );
        $stored  = get_post_field( 'post_title', $post_id );

        $this->assertStringContainsString( '&amp;', $stored, 'WordPress keeps the title with entities' );

        $data = $this->request( 'GET', '/wpuf/v1/forms/' . $form . '/schema', [ 'post_id' => $post_id ] )->get_data();
        $this->assertSame( 'Tom & Jerry <3 "Q"', $data['fields'][0]['value'], 'the input shows the text, not the entities' );

        $row = wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Account\Account_Service::class )->post_row( get_post( $post_id ) );
        $this->assertSame( 'Tom & Jerry <3 "Q"', $row['title'], 'the posts list shows the text, not the entities' );

        $this->request( 'POST', '/wpuf/v1/forms/' . $form . '/submissions/' . $post_id, $this->submission( $form, [ 'post_title' => $data['fields'][0]['value'], 'wpuf_nonce' => wp_create_nonce( 'wpuf_form_add' ) ] ) );
        $this->assertSame( $stored, get_post_field( 'post_title', $post_id ), 'saving the shown value back changes nothing' );
    }

    public function test_edit_schema_closes_for_a_role_the_form_does_not_allow() {
        $owner = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $form  = $this->form();

        wp_set_current_user( $owner );
        $created = $this->request( 'POST', '/wpuf/v1/forms/' . $form . '/submissions', $this->submission( $form ) )->get_data();
        $post_id = (int) url_to_postid( $created['redirect_to'] );

        update_post_meta( $form, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $form ), [ 'post_permission' => 'role_base', 'roles' => [ 'editor' ] ] ) );

        $data = $this->request( 'GET', '/wpuf/v1/forms/' . $form . '/schema', [ 'post_id' => $post_id ] )->get_data();

        $this->assertFalse( $data['state']['open'], 'classic render_form() refused the edit page for this role too' );
        $this->assertSame( 'role', $data['state']['reason'] );
    }

    public function test_the_legacy_ajax_payload_shape_is_unchanged_for_a_guest_email_error() {
        // The two hard exits of wpuf_get_post_user() now go through Ajax_Abort; outside a collect they still answer the client.
        $this->assertFalse( \WeDevs\Wpuf\Platform\Http\Ajax_Abort::collecting() );

        $error = \WeDevs\Wpuf\Platform\Http\Ajax_Abort::collect(
            function () {
                \WeDevs\Wpuf\Platform\Http\Ajax_Abort::send(
                    [
                        'success' => false,
                        'error'   => 'Invalid email address.',
                    ]
                );
            }
        );

        $this->assertWPError( $error );
        $this->assertSame( 'Invalid email address.', $error->get_error_message() );
        $this->assertFalse( \WeDevs\Wpuf\Platform\Http\Ajax_Abort::collecting(), 'the collect depth is reset' );
    }

    public function test_submit_builds_the_admin_side_submission_hooks_once() {
        // A classic submit runs on admin-ajax with the admin layer built; the REST submit
        // builds its submission hooks (post templates, then add-ons on the action) itself.
        $user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user_id );
        $form_id = $this->form();

        $this->assertSame( 0, did_action( 'wpuf_frontend_submission_hooks' ) );

        $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id ) );
        $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id ) );

        $this->assertSame( 1, did_action( 'wpuf_frontend_submission_hooks' ), 'once per request' );
        $this->assertTrue(
            wpuf()->platform()->has( \WeDevs\Wpuf\Admin\Forms\Post\Templates\Post_Form_Templates::class ),
            'the post form templates service is built for the submit'
        );
    }

    public function test_embed_needs_a_user_who_may_write_posts() {
        $form_id = $this->form();
        $path    = '/wpuf/v1/forms/' . $form_id . '/embed';
        $url     = [ 'url' => 'https://example.com/video' ];

        wp_set_current_user( 0 );
        $this->assertSame( 401, $this->request( 'POST', $path, $url )->get_status() );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertSame( 403, $this->request( 'POST', $path, $url )->get_status(), 'no server-side fetch for subscribers' );

        add_filter( 'pre_oembed_result', $stub = function () {
            return '<iframe src="https://example.com/embed"></iframe>';
        } );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $response = $this->request( 'POST', $path, $url );
        remove_filter( 'pre_oembed_result', $stub );

        $this->assertSame( 200, $response->get_status() );
        $this->assertStringContainsString( 'iframe', $response->get_data()['html'] );
    }

    public function test_embed_skips_discovery_and_local_urls() {
        $path = '/wpuf/v1/forms/' . $this->form() . '/embed';
        $args = null;

        add_filter( 'pre_oembed_result', $stub = function ( $result, $url, $oembed_args ) use ( &$args ) {
            $args = $oembed_args;

            return '<iframe src="https://example.com/embed"></iframe>';
        }, 10, 3 );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );

        $local  = $this->request( 'POST', $path, [ 'url' => 'http://127.0.0.1/video' ] );
        $public = $this->request( 'POST', $path, [ 'url' => 'https://example.com/video' ] );
        remove_filter( 'pre_oembed_result', $stub );

        $this->assertSame( 400, $local->get_status() );
        $this->assertSame( 200, $public->get_status() );
        $this->assertFalse( $args['discover'] );
    }

    /**
     * The newest post of a user.
     *
     * @param int $user_id User
     *
     * @return WP_Post
     */
    private function newest_post( $user_id ) {
        return get_posts(
            [
                'author'      => $user_id,
                'post_status' => 'any',
                'numberposts' => 1,
                'orderby'     => 'ID',
            ]
        )[0];
    }

    /**
     * A Tags field typed as text (comma separated names).
     *
     * @return array
     */
    private function text_tags_field() {
        return [
            'input_type'   => 'taxonomy',
            'template'     => 'taxonomy',
            'type'         => 'text',
            'name'         => 'post_tag',
            'label'        => 'Tags',
            'required'     => 'no',
            'is_meta'      => 'no',
            'exclude_type' => 'exclude',
            'exclude'      => [],
            'wpuf_cond'    => [ 'condition_status' => 'no' ],
        ];
    }

    /**
     * A post stores only what the form's own fields offer: a category, tags or
     * a publish date sent for fields the form does not have are ignored.
     */
    public function test_submit_ignores_a_category_tags_and_publish_date_the_form_has_no_field_for() {
        $user = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $user );
        $form_id  = $this->form();
        $featured = self::factory()->category->create( [ 'name' => 'Featured' ] );

        $response = $this->request(
            'POST',
            '/wpuf/v1/forms/' . $form_id . '/submissions',
            $this->submission(
                $form_id,
                [
                    'category'             => [ $featured ],
                    'tags'                 => 'spam1,spam2',
                    'wpuf_is_publish_time' => [ 'x' ],
                    'post_date'            => '2001-01-01 00:00:00',
                ]
            )
        );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $post = $this->newest_post( $user );
        $this->assertNotContains( $featured, wp_get_post_categories( $post->ID ) );
        $this->assertSame( [], wp_get_post_tags( $post->ID, [ 'fields' => 'names' ] ) );
        $this->assertEmpty( term_exists( 'spam1', 'post_tag' ), 'no junk tag is created' );
        $this->assertNotSame( '2001-01-01 00:00:00', $post->post_date );
    }

    /**
     * Editing a post keeps its date and comment setting whatever the request
     * sends, and an edit is never handled as a new post (no "new post" mail).
     */
    public function test_editing_a_post_keeps_its_date_and_comment_setting_and_sends_no_new_post_mail() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id = $this->form();
        $this->assertSame( 200, $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id ) )->get_status() );
        $post = $this->newest_post( $user );

        $subjects = [];
        add_filter(
            'pre_wp_mail',
            function ( $result, $atts ) use ( &$subjects ) {
                $subjects[] = $atts['subject'];

                return true;
            },
            10,
            2
        );

        $response = $this->request(
            'POST',
            '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post->ID,
            $this->submission(
                $form_id,
                [
                    'post_title'       => 'Edited',
                    'post_id'          => $post->ID,
                    'post_date'        => '2001-01-01 00:00:00',
                    'comment_status'   => 'closed',
                    'wpuf_form_status' => 'new',
                ]
            )
        );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $edited = get_post( $post->ID );
        $this->assertSame( 'Edited', $edited->post_title );
        $this->assertSame( $post->post_date, $edited->post_date );
        $this->assertSame( $post->comment_status, $edited->comment_status );
        $this->assertNotContains( 'New post created', $subjects );
    }

    /**
     * Editing a post keeps its post type when the form was switched to
     * another post type after the post was written.
     */
    public function test_editing_a_post_keeps_its_post_type_after_the_form_changed_post_type() {
        $user = self::factory()->user->create( [ 'role' => 'editor' ] );
        wp_set_current_user( $user );
        $form_id = $this->form();
        $post    = self::factory()->post->create( [ 'post_author' => $user ] );
        update_post_meta( $post, '_wpuf_form_id', $form_id );
        update_post_meta( $form_id, 'wpuf_form_settings', array_merge( wpuf_get_form_settings( $form_id ), [ 'post_type' => 'page' ] ) );

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post, $this->submission( $form_id, [ 'post_title' => 'Edited', 'post_id' => $post ] ) );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertSame( 'post', get_post_type( $post ) );
        $this->assertSame( 'Edited', get_the_title( $post ) );
    }

    /**
     * Save Draft on the edit page of a published post saves the changes and
     * keeps the post published with its comment setting.
     */
    public function test_save_draft_on_a_published_post_keeps_it_published_with_its_comment_setting() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id = $this->form();
        $post    = self::factory()->post->create(
            [
                'post_author'    => $user,
                'post_status'    => 'publish',
                'comment_status' => 'closed',
            ]
        );
        update_post_meta( $post, '_wpuf_form_id', $form_id );

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id, [ 'post_title' => 'Changed', 'post_id' => $post ] ) );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $saved = get_post( $post );
        $this->assertSame( 'Changed', $saved->post_title );
        $this->assertSame( 'publish', $saved->post_status );
        $this->assertSame( 'closed', $saved->comment_status );
    }

    /**
     * wpuf-pro#2075: a post the form did not make is not an edit. An own attachment is never
     * edited into a post, and a charging form never publishes a post it did not make.
     */
    public function test_a_post_the_form_did_not_make_is_not_edited_around_the_payment_gate() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id    = $this->form();
        $attachment = self::factory()->attachment->create( [ 'post_author' => $user, 'post_title' => 'photo' ] );

        $response = $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $attachment, $this->submission( $form_id, [ 'post_title' => 'Published for free' ] ) );
        $this->assertGreaterThanOrEqual( 400, $response->get_status() );
        $this->assertSame( 'attachment', get_post_type( $attachment ) );
        $this->assertSame( 'photo', get_the_title( $attachment ) );

        // An own post made without a form, edited through a pay-per-post form.
        $paid = $this->form( [ 'payment_options' => 'true', 'choose_payment_option' => 'enable_pay_per_post', 'pay_per_post_cost' => '5' ] );
        $post = self::factory()->post->create( [ 'post_author' => $user, 'post_status' => 'draft', 'post_title' => 'mine' ] );

        $response = $this->request( 'PUT', '/wpuf/v1/forms/' . $paid . '/submissions/' . $post, $this->submission( $paid, [ 'post_title' => 'Published for free' ] ) );
        $this->assertGreaterThanOrEqual( 400, $response->get_status() );
        $this->assertSame( 'draft', get_post_status( $post ) );
        $this->assertSame( 'mine', get_the_title( $post ) );
    }

    /**
     * A paid pay-per-post post stays paid and online when it is edited, saved as a draft or sent from an old tab, also
     * with the flag an old Save Draft left on it. An unpaid one still waits for its payment.
     */
    public function test_a_paid_post_stays_paid_when_it_is_edited() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );

        foreach ( [ 'publish', 'draft' ] as $status ) {
            $form = $this->form( [ 'payment_options' => 'true', 'choose_payment_option' => 'enable_pay_per_post', 'pay_per_post_cost' => '5', 'post_status' => $status, 'edit_post_status' => 'publish' ] );
            $send = function ( $post, array $values, $method = 'PUT', $route = 'submissions' ) use ( $form ) {
                $path = '/wpuf/v1/forms/' . $form . '/' . $route . ( 'PUT' === $method ? '/' . $post : '' );

                return $this->request( $method, $path, $this->submission( $form, [ 'post_title' => 'Changed', 'post_id' => $post ] + $values ) );
            };

            foreach ( [ '', '1' ] as $flag ) {
                $post = self::factory()->post->create( [ 'post_author' => $user, 'post_status' => $status ] );
                update_post_meta( $post, '_wpuf_form_id', $form );
                update_post_meta( $post, '_wpuf_order_id', 'order-' . $post );
                update_post_meta( $post, '_wpuf_payment_status', 'completed' );
                update_post_meta( $post, '_wpuf_draft_pending', $flag );

                // Twice: the first edit set the payment back, the second took the post offline.
                foreach ( [ $send( $post, [] ), $send( $post, [] ), $send( $post, [], 'POST', 'drafts' ), $send( $post, [ 'wpuf_form_status' => 'new' ] ) ] as $step => $response ) {
                    $this->assertSame( 200, $response->get_status(), $status . $flag . $step . wp_json_encode( $response->get_data() ) );
                    $this->assertStringNotContainsString( 'wpuf_pay', (string) wp_json_encode( $response->get_data() ), $status . $flag . $step );
                }

                $this->assertSame( 'completed', get_post_meta( $post, '_wpuf_payment_status', true ), $status . $flag );
                $this->assertNotSame( 'pending', get_post_status( $post ), $status . $flag );
            }

            $draft = self::factory()->post->create( [ 'post_author' => $user, 'post_status' => 'draft' ] );
            update_post_meta( $draft, '_wpuf_form_id', $form );
            update_post_meta( $draft, '_wpuf_draft_pending', '1' );
            $response = $send( $draft, [] );
            $this->assertSame( [ 'pending', 'pending' ], [ get_post_status( $draft ), get_post_meta( $draft, '_wpuf_payment_status', true ) ] );
            $this->assertStringContainsString( 'wpuf_pay', (string) wp_json_encode( $response->get_data() ) );
        }
    }

    /**
     * A form field named after a reserved post meta key (WordPress's own, the WPUF state) is never saved.
     */
    public function test_submit_never_writes_a_reserved_post_meta_key() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $form_id = $this->form();

        foreach ( [ '_wp_page_template', '_wpuf_form_id', 'city' ] as $i => $name ) {
            wpuf_insert_form_field( $form_id, [ 'template' => 'text_field', 'input_type' => 'text', 'name' => $name, 'label' => $name, 'is_meta' => 'yes', 'required' => 'no', 'wpuf_cond' => null ], null, 10 + $i );
        }

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id, [ '_wp_page_template' => '../../evil.php', '_wpuf_form_id' => '99999', 'city' => 'Dhaka' ] ) );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $post_id = (int) url_to_postid( $response->get_data()['redirect_to'] );
        $this->assertSame( 'Dhaka', get_post_meta( $post_id, 'city', true ) );
        $this->assertNotSame( '../../evil.php', get_post_meta( $post_id, '_wp_page_template', true ) );
        $this->assertSame( (string) $form_id, get_post_meta( $post_id, '_wpuf_form_id', true ) );
    }

    /**
     * Save Draft on an existing post writes only the columns its form has, as text, and keeps the post type.
     */
    public function test_save_draft_on_an_existing_post_writes_only_the_form_columns() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id = $this->form();
        $post    = self::factory()->post->create(
            [
                'post_author'  => $user,
                'post_status'  => 'draft',
                'post_content' => 'Live body',
                'post_excerpt' => 'Live excerpt',
            ]
        );
        update_post_meta( $post, '_wpuf_form_id', $form_id );

        // No post_content sent, an excerpt the form has no field for, an array title.
        $input = $this->submission( $form_id, [ 'post_id' => $post, 'post_excerpt' => 'Injected', 'post_title' => [ 'a' => [ 'b' ] ] ] );
        unset( $input['post_content'] );
        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $input );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $saved = get_post( $post );
        $this->assertSame( 'Live body', $saved->post_content );
        $this->assertSame( 'Live excerpt', $saved->post_excerpt );
        $this->assertNotSame( 'Array', $saved->post_title );
        $this->assertSame( 'post', $saved->post_type );
    }

    /**
     * A draft keeps the type of the user's own post that no form made (the form's type is not forced on it).
     */
    public function test_save_draft_keeps_the_post_type_of_an_existing_post() {
        $user = self::factory()->user->create( [ 'role' => 'editor' ] );
        wp_set_current_user( $user );
        $form_id = $this->form( [ 'draft_post' => 'true' ] );
        $page    = self::factory()->post->create( [ 'post_author' => $user, 'post_type' => 'page', 'post_status' => 'draft' ] );

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id, [ 'post_title' => 'Still a page', 'post_id' => $page ] ) );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertSame( 'page', get_post_type( $page ) );
        $this->assertSame( 'Still a page', get_the_title( $page ) );
    }

    /**
     * The edit form fills a Text taxonomy field with the post's term names,
     * as the visitor types them, never with term ids.
     */
    public function test_edit_form_fills_a_text_taxonomy_field_with_term_names() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id = $this->form();
        wpuf_insert_form_field( $form_id, $this->text_tags_field(), 0, 99 );
        $post = self::factory()->post->create( [ 'post_author' => $user ] );
        update_post_meta( $post, '_wpuf_form_id', $form_id );
        wp_set_post_terms( $post, [ 'Alpha', 'Beta' ], 'post_tag' );

        $response = $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema', [ 'post_id' => $post ] );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $tags = wp_list_pluck( $response->get_data()['fields'], 'value', 'name' );
        $this->assertSame( 'Alpha, Beta', $tags['post_tag'] );
    }

    /**
     * A blank name between two commas in a Text taxonomy field is skipped;
     * the other names become the post's terms.
     */
    public function test_a_blank_name_between_commas_in_a_text_taxonomy_field_is_skipped() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id = $this->form();
        wpuf_insert_form_field( $form_id, $this->text_tags_field(), 0, 99 );

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id, [ 'post_tag' => 'alpha, , beta' ] ) );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertEqualsCanonicalizing( [ 'alpha', 'beta' ], wp_get_post_tags( $this->newest_post( $user )->ID, [ 'fields' => 'names' ] ) );
    }

    /**
     * A form's Publish Time date field.
     *
     * @param string $format The field's date picker format
     *
     * @return int Form id
     */
    private function form_with_publish_time( $format ) {
        $form_id = $this->form();
        wpuf_insert_form_field(
            $form_id,
            [
                'input_type'      => 'date',
                'template'        => 'date_field',
                'name'            => 'publish_on',
                'label'           => 'Publish on',
                'format'          => $format,
                'time'            => 'yes',
                'is_publish_time' => 'yes',
                'is_meta'         => 'yes',
                'required'        => 'no',
                'wpuf_cond'       => [ 'condition_status' => 'no' ],
            ],
            0,
            99
        );

        return $form_id;
    }

    /**
     * The Publish Time date field dates the post, its value read in the
     * field's own date format (month first or day first).
     */
    public function test_publish_time_field_dates_the_post_in_the_fields_own_format() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );

        foreach ( [ [ 'mm/dd/yy', '08/20/2024 02:07' ], [ 'dd/mm/yy', '20/08/2024 02:07' ], [ '', '20-08-2024 02:07' ] ] as [ $format, $value ] ) {
            $form_id  = $this->form_with_publish_time( $format );
            $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id, [ 'publish_on' => $value ] ) );

            $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
            $this->assertSame( '2024-08-20 02:07:00', $this->newest_post( $user )->post_date, $value );
        }
    }

    /**
     * Both UIs' submit handlers read a publish time with
     * wpuf_publish_time_timestamp(): 12-hour times and month names count,
     * and a value that is not a date gives no date (the post is dated now,
     * never 1970). The Pro date field refuses these values before a REST
     * submit, so the reader is checked on its own.
     */
    public function test_publish_time_reads_12_hour_times_and_month_names() {
        $this->assertSame( '2024-08-20 14:07:00', gmdate( 'Y-m-d H:i:s', wpuf_publish_time_timestamp( '08/20/2024 2:07 pm', 'mm/dd/yy' ) ) );
        $this->assertSame( '2024-08-20 00:07:00', gmdate( 'Y-m-d H:i:s', wpuf_publish_time_timestamp( '20/08/2024 12:07 am', 'dd/mm/yy' ) ) );
        $this->assertSame( '2024-08-20 00:00:00', gmdate( 'Y-m-d H:i:s', wpuf_publish_time_timestamp( 'August 20, 2024', 'MM d, yy' ) ) );
        $this->assertFalse( wpuf_publish_time_timestamp( 'not a date 02:07', 'mm/dd/yy' ) );
    }

    /**
     * Save Draft on an own post no form made does not tie it to the form: the next submit still passes
     * the form's gate instead of counting as an edit (wpuf-pro#2075, through the draft route).
     */
    public function test_save_draft_does_not_turn_an_own_post_into_an_entry_of_the_form() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id = $this->form( [ 'post_status' => 'pending', 'edit_post_status' => 'publish', 'draft_post' => 'true' ] );
        $post    = self::factory()->post->create( [ 'post_author' => $user, 'post_status' => 'draft' ] );

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id, [ 'post_id' => $post ] ) );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertSame( '', get_post_meta( $post, '_wpuf_form_id', true ) );

        $response = $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post, $this->submission( $form_id ) );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertSame( 'pending', get_post_status( $post ), 'moderated like a new post' );
    }

    /**
     * A closed form (here: its role rule) takes no draft into an own post it did not make.
     */
    public function test_save_draft_on_an_own_post_needs_the_forms_role() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id = $this->form( [ 'post_permission' => 'role_base', 'roles' => [ 'editor' ] ] );
        $post    = self::factory()->post->create( [ 'post_author' => $user, 'post_status' => 'draft', 'post_title' => 'mine' ] );

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id, [ 'post_id' => $post ] ) );

        $this->assertSame( 403, $response->get_status() );
        $this->assertSame( 'mine', get_the_title( $post ) );
    }

    /**
     * A draft files the post only under terms the field offers.
     */
    public function test_save_draft_keeps_out_a_term_the_field_does_not_offer() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $offered = self::factory()->category->create();
        $hidden  = self::factory()->category->create();
        $form_id = $this->form( [ 'draft_post' => 'true' ] );
        wpuf_insert_form_field( $form_id, [ 'template' => 'taxonomy', 'input_type' => 'taxonomy', 'name' => 'category', 'type' => 'checkbox', 'label' => 'Category', 'is_meta' => 'no', 'required' => 'no', 'exclude_type' => 'include', 'exclude' => [ $offered ], 'wpuf_cond' => null ], null, 20 );

        foreach ( [ $hidden => false, $offered => true ] as $term => $stored ) {
            $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $this->submission( $form_id, [ 'category' => [ (string) $term ] ] ) );
            $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
            $this->assertSame( $stored, has_category( $term, $response->get_data()['post_id'] ) );
        }
    }

    /**
     * A Category field hidden from this user by its visibility setting is not theirs to set.
     */
    public function test_submit_ignores_a_category_field_hidden_from_the_user() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $term    = self::factory()->category->create();
        $form_id = $this->form();
        wpuf_insert_form_field( $form_id, [ 'template' => 'taxonomy', 'input_type' => 'taxonomy', 'name' => 'category', 'type' => 'checkbox', 'label' => 'Category', 'is_meta' => 'no', 'required' => 'no', 'css' => '', 'wpuf_cond' => null, 'wpuf_visibility' => [ 'selected' => 'logged_in', 'choices' => [ 'administrator' ] ] ], null, 20 );

        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id, [ 'category' => [ (string) $term ] ] ) );
        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        $this->assertFalse( has_category( $term, (int) url_to_postid( $response->get_data()['redirect_to'] ) ) );
    }

    private function category_form( array $field = [], array $settings = [] ) {
        $form_id = $this->form( $settings );
        wpuf_insert_form_field( $form_id, array_merge( [ 'template' => 'taxonomy', 'input_type' => 'taxonomy', 'name' => 'category', 'type' => 'checkbox', 'label' => 'Category', 'is_meta' => 'no', 'required' => 'no', 'css' => '', 'wpuf_cond' => null ], $field ), null, 20 );

        return $form_id;
    }

    private function own_post( $form_id, array $args = [] ) {
        $post = self::factory()->post->create( array_merge( [ 'post_author' => get_current_user_id() ], $args ) );
        update_post_meta( $post, '_wpuf_form_id', $form_id );

        return $post;
    }

    private function categories( $post ) {
        $ids = wp_get_post_categories( $post );
        sort( $ids );

        return $ids;
    }

    /**
     * A term is picked by id: its name sent as text files no draft, and a submit is refused, also
     * when the field sits in a conditional step.
     */
    public function test_a_category_sent_by_name_is_not_stored() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $offered = self::factory()->category->create();
        $hidden  = self::factory()->category->create( [ 'name' => 'Staff Only' ] );
        $form_id = $this->category_form( [ 'exclude_type' => 'include', 'exclude' => [ $offered ] ], [ 'draft_post' => 'true' ] );
        wpuf_insert_form_field( $form_id, [ 'template' => 'step_start', 'input_type' => 'step_start', 'name' => 'step', 'label' => 'Step', 'wpuf_cond' => [ 'condition_status' => 'yes' ] ], null, 19 );

        foreach ( [ 'drafts' => 200, 'submissions' => 400 ] as $way => $status ) {
            $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/' . $way, $this->submission( $form_id, [ 'category' => 'Staff Only' ] ) );
            $this->assertSame( $status, $response->get_status(), wp_json_encode( $response->get_data() ) );
            $posts = get_posts( [ 'post_type' => 'post', 'post_status' => 'any', 'fields' => 'ids', 'orderby' => 'ID', 'numberposts' => -1 ] );
            $this->assertCount( 1, $posts, 'only the draft is saved' );
            $this->assertNotContains( $hidden, $this->categories( $posts[0] ), $way );
        }

        // Left out, or one of the offered terms: the submit goes through.
        foreach ( [ [], [ 'category' => [ (string) $offered ] ] ] as $input ) {
            $this->assertSame( 200, $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id, $input ) )->get_status() );
        }
    }

    /**
     * An Ajax field sends the names of the terms it suggests: they are stored as terms, in a plain form,
     * a conditional step and a column. A name it does not offer is refused.
     */
    public function test_an_ajax_field_stores_the_terms_it_suggests_by_name() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $books  = self::factory()->category->create( [ 'name' => 'Books & Maps' ] );
        $year   = self::factory()->category->create( [ 'name' => '2024' ] );
        $staff  = self::factory()->category->create( [ 'name' => 'Staff Only' ] );
        $twin   = self::factory()->category->create( [ 'name' => 'Twin' ] );
        $parent = self::factory()->category->create( [ 'name' => 'Parent' ] );
        $child  = self::factory()->category->create( [ 'name' => 'Twin', 'slug' => 'twin-child', 'parent' => $parent ] );
        $field  = [ 'type' => 'ajax', 'required' => 'yes', 'exclude_type' => 'include', 'exclude' => [ $books, $year, $child ] ];

        foreach ( [ 'plain', 'step' ] as $place ) {
            $form_id = $this->category_form( $field, [ 'edit_post_status' => 'publish' ] );

            if ( 'step' === $place ) {
                wpuf_insert_form_field( $form_id, [ 'template' => 'step_start', 'input_type' => 'step_start', 'name' => 'step', 'label' => 'Step', 'wpuf_cond' => [ 'condition_status' => 'yes' ] ], null, 19 );
            }

            foreach ( [ 'Books & Maps' => [ $books ], '2024, books & maps, ' => [ $books, $year ], 'Twin' => [ $child ], (string) $books => [ $books ], 'Twin ' => [ $child ] ] as $typed => $stored ) {
                $response = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id, [ 'category' => (string) $typed ] ) );
                $this->assertSame( 200, $response->get_status(), $place . $typed . wp_json_encode( $response->get_data() ) );
                $post = get_posts( [ 'post_type' => 'post', 'post_status' => 'any', 'fields' => 'ids', 'orderby' => 'ID', 'numberposts' => 1 ] )[0];
                $this->assertSame( $stored, $this->categories( $post ), $place . ' ' . $typed );
            }

            // The edit form shows names; sent back untouched they stay, emptied they go.
            $value = array_column( $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema', [ 'post_id' => $post ] )->get_data()['fields'], 'value', 'name' )['category'];
            $this->assertSame( 'Twin', $value );
            $this->assertSame( 200, $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post, $this->submission( $form_id, [ 'category' => $value ] ) )->get_status() );
            $this->assertSame( [ $child ], $this->categories( $post ) );

            foreach ( [ 'Staff Only', 'Books & Maps, Staff Only', 'Nothing like this', (string) $staff ] as $typed ) {
                $this->assertSame( 400, $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/submissions', $this->submission( $form_id, [ 'category' => $typed ] ) )->get_status(), $place . ' ' . $typed );
            }
        }

        $this->assertNull( term_exists( 'Nothing like this' ), 'no term is made' );

        $form_id = $this->category_form( [ 'required' => 'no' ] + $field, [ 'edit_post_status' => 'publish' ] );
        $post    = $this->own_post( $form_id, [ 'post_category' => [ $books ] ] );
        $this->assertSame( 200, $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post, $this->submission( $form_id, [ 'category' => '' ] ) )->get_status() );
        $this->assertNotContains( $books, $this->categories( $post ) );
    }

    /**
     * Terms that share a name, differ in an accent or hold a comma: the one that was picked is saved, and an
     * untouched edit changes nothing. Ajax and Text fields, the save code of both designs.
     */
    public function test_typed_terms_with_similar_names_are_not_swapped() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $make = function ( $name, $slug, $parent = 0 ) {
            return self::factory()->category->create( compact( 'name', 'slug', 'parent' ) );
        };
        $a        = $make( 'Parent A', 'pa' );
        $b        = $make( 'Parent B', 'pb' );
        $twin_a   = $make( 'Twin', 'twin-a', $a );
        $twin_b   = $make( 'Twin', 'twin-b', $b );
        $cafe     = $make( 'Cafe', 'cafe-plain' );
        $accent   = $make( 'Café', 'cafe-accent' );
        $fish     = $make( 'Fish', 'fish' );
        $chips    = $make( 'Chips', 'chips' );
        $both     = $make( 'Fish, Chips', 'fish-and-chips' );
        $legacy   = new class() {
            use \WeDevs\Wpuf\Legacy\Frontend\FieldableTrait;

            public $form_settings = [ 'post_type' => 'post' ];
        };

        foreach ( [ 'ajax', 'text' ] as $type ) {
            $form_id = $this->category_form( [ 'type' => $type ], [ 'edit_post_status' => 'publish' ] );
            $url     = '/wpuf/v1/forms/' . $form_id . '/submissions';

            foreach ( [ 'Café' => [ $accent ], 'Cafe' => [ $cafe ], 'café' => null, 'Fish, Chips' => [ $both ], 'Cafe, Fish, Chips, Twin' => null ] as $typed => $stored ) {
                $response = $this->request( 'POST', $url, $this->submission( $form_id, [ 'category' => $typed ] ) );
                $this->assertSame( 200, $response->get_status(), $type . $typed . wp_json_encode( $response->get_data() ) );

                if ( $stored ) {
                    $post = get_posts( [ 'post_type' => 'post', 'post_status' => 'any', 'fields' => 'ids', 'orderby' => 'ID', 'numberposts' => 1 ] )[0];
                    $this->assertSame( $stored, $this->categories( $post ), $type . ' ' . $typed );
                }
            }

            foreach ( [ [ $twin_a ], [ $twin_b ], [ $twin_a, $twin_b ], [ $cafe ], [ $accent ], [ $cafe, $accent ], [ $both ], [ $fish, $chips ], [ $fish, $chips, $both ], [ $twin_b, $accent, $both ] ] as $terms ) {
                sort( $terms );
                $post  = $this->own_post( $form_id, [ 'post_category' => $terms ] );
                $value = array_column( $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema', [ 'post_id' => $post ] )->get_data()['fields'], 'value', 'name' )['category'];

                $this->assertSame( 200, $this->request( 'PUT', $url . '/' . $post, $this->submission( $form_id, [ 'category' => $value ] ) )->get_status(), $type . $value );
                $this->assertSame( $terms, $this->categories( $post ), $type . ' ' . $value );

                // The classic save code.
                $_REQUEST['_wpnonce'] = wp_create_nonce( 'wpuf_form_add' );
                $_POST['category']    = wp_slash( $value );
                $legacy->set_custom_taxonomy( $post, [ [ 'name' => 'category', 'type' => $type, 'exclude_type' => 'exclude', 'exclude' => [] ] ] );
                unset( $_POST['category'], $_REQUEST['_wpnonce'] );
                $this->assertSame( $terms, $this->categories( $post ), 'classic ' . $type . ' ' . $value );
            }
        }
    }

    /**
     * Saves with the code of the new design and with the classic copy.
     */
    private function savers() {
        return [
            'new'     => new class() {
                use \WeDevs\Wpuf\Traits\FieldableTrait;

                public $form_settings = [ 'post_type' => 'post' ];
            },
            'classic' => new class() {
                use \WeDevs\Wpuf\Legacy\Frontend\FieldableTrait;

                public $form_settings = [ 'post_type' => 'post' ];
            },
        ];
    }

    /**
     * A term the field no longer offers was not on the form: an edit keeps it. The site's and the
     * form's default category make way for a pick.
     */
    public function test_an_edit_keeps_terms_the_field_does_not_offer() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $books   = self::factory()->category->create( [ 'name' => 'Books' ] );
        $maps    = self::factory()->category->create( [ 'name' => 'Maps' ] );
        $staff   = self::factory()->category->create( [ 'name' => 'Staff' ] );
        $form_d  = self::factory()->category->create( [ 'name' => 'Form default' ] );
        $site_d  = (int) get_option( 'default_category' );
        $offered = [ 'exclude_type' => 'include', 'exclude' => [ $books, $maps ] ];

        foreach ( [ 'checkbox', 'multiselect', 'select' ] as $type ) {
            $form_id = $this->category_form( [ 'type' => $type ] + $offered, [ 'edit_post_status' => 'publish', 'default_cat' => [ $form_d ] ] );
            $one     = 'select' === $type;

            foreach ( [
                'untouched'       => [ [ $books, $staff ], $books, $one ? [ $books ] : [ $books, $staff ] ],
                'emptied'         => [ [ $books, $staff ], '0', [ $staff ] ],
                'another pick'    => [ [ $books, $staff ], $maps, $one ? [ $maps ] : [ $maps, $staff ] ],
                'only the hidden' => [ [ $staff ], $one ? '-1' : '0', [ $staff ] ],
                'site default'    => [ [ $site_d ], $books, [ $books ] ],
                'form default'    => [ [ $form_d ], $books, [ $books ] ],
            ] as $case => list( $has, $sent, $expected ) ) {
                sort( $expected );
                $post = $this->own_post( $form_id, [ 'post_category' => $has ] );
                $sent = is_int( $sent ) && ! $one ? [ (string) $sent ] : (string) $sent;

                $this->assertSame( 200, $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post, $this->submission( $form_id, [ 'category' => $sent ] ) )->get_status(), "$type $case" );
                $this->assertSame( $expected, $this->categories( $post ), "$type $case" );

                wp_set_post_categories( $post, $has );
                $_REQUEST['_wpnonce'] = wp_create_nonce( 'wpuf_form_add' );
                $_POST['category']    = $sent;
                $_POST['post_id']     = $post;
                $this->savers()['classic']->set_custom_taxonomy( $post, [ [ 'name' => 'category', 'type' => $type ] + $offered ] );
                unset( $_POST['category'], $_POST['post_id'], $_REQUEST['_wpnonce'] );
                $this->assertSame( $expected, $this->categories( $post ), "classic $type $case" );
            }
        }
    }

    /**
     * A list left empty (0, or -1 from a select): a new post keeps the default it got, an edit is
     * emptied. The form's default never replaces what another field stored, whatever their order.
     */
    public function test_an_empty_list_leaves_the_other_taxonomies_and_the_default_of_a_new_post() {
        register_taxonomy( 'wpuf_topic', 'post', [ 'hierarchical' => true ] );
        $_REQUEST['_wpnonce'] = wp_create_nonce( 'wpuf_form_add' );
        $site  = (int) get_option( 'default_category' );
        $books = self::factory()->category->create( [ 'name' => 'Books' ] );
        $form  = self::factory()->category->create( [ 'name' => 'Form default' ] );
        $topic = self::factory()->term->create( [ 'taxonomy' => 'wpuf_topic' ] );
        $all   = [ 'exclude_type' => 'exclude', 'exclude' => [] ];

        foreach ( $this->savers() as $copy => $saver ) {
            foreach ( [ 'multiselect' => '0', 'checkbox' => '0', 'select' => '-1' ] as $type => $empty ) {
                $category = [ 'name' => 'category', 'type' => $type ] + $all;
                $other    = [ 'name' => 'wpuf_topic', 'type' => $type ] + $all;
                $run      = function ( $fields, $posted, $has, $is_edit ) use ( $saver ) {
                    $post = self::factory()->post->create( [ 'post_category' => $has ] );
                    $_POST = $posted + ( $is_edit ? [ 'post_id' => $post ] : [] );
                    $saver->set_custom_taxonomy( $post, $fields );
                    $_POST = [];

                    return $post;
                };

                $saver->form_settings = [ 'post_type' => 'post' ];
                $this->assertSame( [ $site ], $this->categories( $run( [ $category ], [ 'category' => $empty ], [], false ) ), "$copy $type new" );
                $this->assertSame( [], $this->categories( $run( [ $category ], [ 'category' => $empty ], [ $books ], true ) ), "$copy $type emptied" );

                $saver->form_settings['default_category'] = [ $form ];
                $this->assertSame( [ $form ], $this->categories( $run( [ $category ], [ 'category' => $empty ], [], false ) ), "$copy $type new, form default" );

                $this->assertSame( [ $form ], $this->categories( $run( [ $category ], [ 'category' => $empty ], [ $books ], true ) ), "$copy $type emptied, form default" );

                // A saved draft that was never submitted is still a new post, also when it is saved again.
                foreach ( [ [ 'default_cat' => '-1' ], [ 'default_cat' => [ $form ] ], [ 'default_category' => [ $form ] ] ] as $settings ) {
                    $saver->form_settings = [ 'post_type' => 'post' ] + $settings;
                    $post                 = self::factory()->post->create( [ 'post_status' => 'draft', 'post_category' => [ $books ] ] );
                    update_post_meta( $post, '_wpuf_draft_pending', 1 );
                    $_POST = [ 'category' => $empty, 'post_id' => $post ];

                    foreach ( [ null, true ] as $is_new ) {
                        $saver->set_custom_taxonomy( $post, [ $category ], $is_new );
                        $this->assertSame( [ is_array( reset( $settings ) ) ? $form : $site ], $this->categories( $post ), "$copy $type draft " . key( $settings ) );
                    }
                }

                // A draft filed by an admin, saved without its category (a condition hides the field).
                $saver->form_settings = [ 'post_type' => 'post', 'default_category' => [ $form ] ];
                wp_set_post_categories( $post, [ $books ] );
                $_POST = [ 'wpuf_topic' => $empty, 'post_id' => $post ];
                $saver->set_custom_taxonomy( $post, [ $category, $other ], true );
                $this->assertSame( [ $books ], $this->categories( $post ), "$copy $type draft, not sent" );

                $_POST = [];

                foreach ( [ [ $category, $other ], [ $other, $category ] ] as $fields ) {
                    foreach ( [ true, false ] as $is_edit ) {
                        $post = $run( $fields, [ 'category' => 'select' === $type ? (string) $books : [ (string) $books ], 'wpuf_topic' => $empty ], [ $books ], $is_edit );
                        $this->assertSame( [ $books ], $this->categories( $post ), "$copy $type picked beside an empty one" );
                    }
                }

                // The category is not part of the request: hidden by a condition, or taken off the form.
                $post = $run( [ $category, $other ], [ 'wpuf_topic' => 'select' === $type ? (string) $topic : [ (string) $topic ] ], [ $books ], true );
                $this->assertSame( [ $books ], $this->categories( $post ), "$copy $type not sent" );
                $this->assertSame( [ $topic ], wp_get_object_terms( $post, 'wpuf_topic', [ 'fields' => 'ids' ] ), "$copy $type other stored" );
            }
        }

        unset( $_REQUEST['_wpnonce'] );
        unregister_taxonomy( 'wpuf_topic' );
    }

    /**
     * Save Draft, Save Draft again, Submit, all with an empty Multi Select: the default stays.
     */
    public function test_a_draft_with_an_empty_list_is_submitted_with_the_default_category() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $form_d = self::factory()->category->create( [ 'name' => 'Form default' ] );

        foreach ( [ (int) get_option( 'default_category' ) => [], $form_d => [ 'default_cat' => [ $form_d ] ] ] as $expected => $settings ) {
            $form_id = $this->category_form( [ 'type' => 'multiselect', 'exclude_type' => 'exclude', 'exclude' => [] ], [ 'post_status' => 'publish', 'draft_post' => 'on' ] + $settings );
            $input   = $this->submission( $form_id, [ 'category' => '0' ] );
            $draft   = $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $input )->get_data();
            $post_id = $draft['post_id'];
            $this->assertSame( [ $expected ], $this->categories( $post_id ), 'draft' );

            $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $input + [ 'post_id' => $post_id ] );
            $this->assertSame( [ $expected ], $this->categories( $post_id ), 'saved again' );

            $this->assertSame( 200, $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post_id, $input + [ 'wpuf_form_status' => 'new' ] )->get_status() );
            $this->assertSame( [ 'publish', [ $expected ] ], [ get_post_status( $post_id ), $this->categories( $post_id ) ], 'submitted' );
        }
    }

    /**
     * A Repeat Field without inner fields (made before 4.1.9) is one stored text: sent as a list by
     * a form that was touched, as the text itself by one that was not.
     */
    public function test_an_old_repeat_field_keeps_its_entries() {
        $old  = [ 'template' => 'repeat_field', 'input_type' => 'repeat', 'name' => 'phones' ];
        $rows = $old + [ 'inner_fields' => [ [ 'template' => 'text_field', 'input_type' => 'text', 'name' => 'a' ] ] ];
        $save = function ( $field, $value ) {
            $_POST = [ 'phones' => wp_slash( $value ) ];
            $meta  = ( $this->savers()['new'] )::prepare_meta_fields( [ $field ] )[0]['phones'];
            $_POST = [];

            return $meta;
        };

        $this->assertSame( 'one | two', $save( $old, [ 'one', 'two' ] ) );
        $this->assertSame( 'one | two', $save( $old, 'one | two' ) );
        $this->assertSame( '', $save( $old, '' ) );
        $this->assertSame( '', $save( $rows, 'no rows' ), 'rows are never a text' );
    }

    /**
     * Both PHP copies print a 0 before the multiselect, so an emptied one is sent, and names in an Ajax box.
     */
    public function test_the_php_taxonomy_field_can_be_emptied_and_shows_names() {
        $term = self::factory()->category->create( [ 'name' => 'Books' ] );
        $post = self::factory()->post->create( [ 'post_category' => [ $term ] ] );

        foreach ( [ '\\WeDevs\\Wpuf\\Fields\\Form_Field_Post_Taxonomy', '\\WeDevs\\Wpuf\\Legacy\\Frontend\\Fields\\Form_Field_Post_Taxonomy' ] as $class ) {
            foreach ( [ 'multiselect' => '/type="hidden" name="category" value="0".*<select/s', 'ajax' => '/<input class="textfield[^>]*value="Books"/' ] as $type => $markup ) {
                ob_start();
                ( new $class( 'Category', 'taxonomy', 'category' ) )->render( [ 'id' => 1, 'name' => 'category', 'label' => 'Category', 'type' => $type, 'required' => 'no', 'exclude_type' => 'exclude', 'exclude' => [], 'css' => '', 'help' => '', 'wpuf_cond' => null ], 7, 'post', $post );
                $this->assertMatchesRegularExpression( $markup, ob_get_clean(), $class . $type );
            }
        }
    }

    /**
     * A name with a backslash is one name: found when it exists, made by a Text field when not.
     */
    public function test_a_term_name_with_a_backslash() {
        $_REQUEST['_wpnonce'] = wp_create_nonce( 'wpuf_form_add' );

        foreach ( $this->savers() as $copy => $saver ) {
            $name = 'C\\D ' . $copy;
            $post = self::factory()->post->create();

            foreach ( [ 'text', 'ajax' ] as $type ) {
                $_POST['category'] = wp_slash( $name );
                $saver->set_custom_taxonomy( $post, [ [ 'name' => 'category', 'type' => $type, 'exclude_type' => 'exclude', 'exclude' => [] ] ] );
                $this->assertSame( [ $name ], wp_get_object_terms( $post, 'category', [ 'fields' => 'names' ] ), $copy . $type );
            }
        }

        unset( $_POST['category'], $_REQUEST['_wpnonce'] );
    }

    /**
     * The same for a taxonomy without parents, in every field type: ids are stored as ids.
     */
    public function test_tags_with_similar_names_are_not_swapped() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        register_taxonomy( 'topic', 'post', [ 'hierarchical' => false, 'public' => true ] );
        $plain   = self::factory()->term->create( [ 'taxonomy' => 'topic', 'name' => 'Cafe', 'slug' => 'cafe-plain' ] );
        $accent  = self::factory()->term->create( [ 'taxonomy' => 'topic', 'name' => 'Café', 'slug' => 'cafe-accent' ] );
        $classes = [
            new class() {
                use \WeDevs\Wpuf\Traits\FieldableTrait;

                public $form_settings = [ 'post_type' => 'post' ];
            },
            new class() {
                use \WeDevs\Wpuf\Legacy\Frontend\FieldableTrait;

                public $form_settings = [ 'post_type' => 'post' ];
            },
        ];

        $_REQUEST['_wpnonce'] = wp_create_nonce( 'wpuf_form_add' );

        foreach ( $classes as $index => $saver ) {
            foreach ( [ 'ajax', 'text', 'select', 'multiselect', 'checkbox' ] as $type ) {
                foreach ( [ [ $accent, 'Café' ], [ $plain, 'Cafe' ] ] as list( $id, $name ) ) {
                    foreach ( [ 'new' => [], 'untouched edit' => [ $id ] ] as $case => $has ) {
                        $post = self::factory()->post->create();
                        wp_set_object_terms( $post, $has, 'topic' );
                        $_POST['topic'] = in_array( $type, [ 'ajax', 'text' ], true ) ? $name : ( 'select' === $type ? (string) $id : [ (string) $id ] );
                        $saver->set_custom_taxonomy( $post, [ [ 'name' => 'topic', 'type' => $type, 'exclude_type' => 'exclude', 'exclude' => [] ] ] );

                        $this->assertSame( [ $id ], wp_get_object_terms( $post, 'topic', [ 'fields' => 'ids' ] ), $index . " $type $name $case" );
                    }
                }
            }
        }

        unset( $_POST['topic'], $_REQUEST['_wpnonce'] );
        unregister_taxonomy( 'topic' );
    }

    /**
     * An untouched edit keeps a choice whose option ends in a space: the classic markup shows it as picked.
     */
    public function test_php_fields_show_a_choice_whose_option_ends_in_a_space() {
        $post    = self::factory()->post->create();
        $options = [ 'red ' => 'Red', '2' => 'Two', 'blue' => 'Blue' ];
        $base    = [ 'label' => 'C', 'required' => 'no', 'is_meta' => 'yes', 'options' => $options, 'prices' => array_fill_keys( array_keys( $options ), '1' ), 'selected' => '', 'first' => '', 'inline' => 'no', 'css' => '', 'help' => '', 'show_price_label' => 'no', 'enable_quantity' => 'no', 'wpuf_cond' => null, 'id' => 1 ];
        $classes = [];

        foreach ( [ 'Dropdown' => 0, 'Radio' => 0, 'Checkbox' => 1, 'MultiDropdown' => 1 ] as $name => $list ) {
            $classes[ '\\WeDevs\\Wpuf\\Fields\\Form_Field_' . $name ]                   = $list;
            $classes[ '\\WeDevs\\Wpuf\\Legacy\\Frontend\\Fields\\Form_Field_' . $name ] = $list;
        }

        if ( class_exists( 'WP_User_Frontend_Pro' ) ) {
            foreach ( [ 'Dropdown' => 0, 'Radio' => 0, 'Checkbox' => 1, 'MultiSelect' => 1 ] as $name => $list ) {
                $classes[ '\\WeDevs\\Wpuf\\Pro\\Fields\\Field_Pricing_' . $name ]                   = $list;
                $classes[ '\\WeDevs\\Wpuf\\Pro\\Legacy\\Frontend\\Fields\\Field_Pricing_' . $name ] = $list;
            }
        }

        foreach ( $classes as $class => $list ) {
            update_post_meta( $post, 'pick', $list ? 'red | 2' : 'red' );
            ob_start();
            ( new $class() )->render( [ 'name' => 'pick' ] + $base, 7, 'post', $post );
            $html = ob_get_clean();
            preg_match_all( '/value="([^"]*)"[^>]*?(?:selected|checked)=/', $html, $picked );

            $this->assertSame( $list ? [ 'red ', '2' ] : [ 'red ' ], $picked[1], $class );
        }
    }

    /**
     * An option may end in a space, its saved value does not: the edit form still shows it as picked.
     */
    public function test_edit_schema_shows_a_choice_whose_option_ends_in_a_space() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $form_id = $this->form();
        $options = [ 'red ' => 'Red', 'blue' => 'Blue' ];
        $saved   = [ 'dropdown_field' => 'red', 'radio_field' => 'red', 'checkbox_field' => 'red | blue', 'multiple_select' => 'red | blue' ];
        $post    = $this->own_post( $form_id );

        foreach ( $saved as $template => $value ) {
            wpuf_insert_form_field( $form_id, [ 'template' => $template, 'input_type' => 'text', 'name' => 'c_' . $template, 'label' => 'C', 'is_meta' => 'yes', 'options' => $options, 'selected' => '', 'css' => '', 'wpuf_cond' => null ], null, 30 );
            update_post_meta( $post, 'c_' . $template, $value );
        }

        $values = array_column( $this->request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema', [ 'post_id' => $post ] )->get_data()['fields'], 'value', 'name' );

        $this->assertSame( 'red ', $values['c_dropdown_field'] );
        $this->assertSame( 'red ', $values['c_radio_field'] );
        $this->assertSame( [ 'red ', 'blue' ], $values['c_checkbox_field'] );
        $this->assertSame( [ 'red ', 'blue' ], $values['c_multiple_select'] );
    }

    /**
     * A post keeps the categories it has: one the field stopped offering (the form sends it back), and
     * all of them when the field is hidden from the user or read-only.
     */
    public function test_an_edit_keeps_the_categories_the_form_may_not_change() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $offered = self::factory()->category->create();
        $old     = self::factory()->category->create();
        $limits  = [ 'exclude_type' => 'include', 'exclude' => [ $offered ] ];
        $hidden  = [ 'wpuf_visibility' => [ 'selected' => 'logged_in', 'choices' => [ 'administrator' ] ] ];

        foreach (
            [
                'no longer offered' => [ $limits, [ (string) $old, (string) $offered ], [ $offered, $old ] ],
                'a foreign term'    => [ $limits, [ (string) self::factory()->category->create() ], [ $old ] ],
                'hidden field'      => [ $hidden, [ (string) $offered ], [ $old ] ],
                'read-only field'   => [ [ 'read_only' => true ], [ (string) $offered ], [ $old ] ],
            ] as $case => $row
        ) {
            $form_id = $this->category_form( $row[0], [ 'edit_post_status' => 'publish' ] );

            foreach ( [ 'drafts', 'submissions' ] as $way ) {
                if ( 'a foreign term' === $case && 'submissions' === $way ) {
                    continue; // Submit answers with an error there.
                }

                $post     = $this->own_post( $form_id, [ 'post_status' => 'drafts' === $way ? 'draft' : 'publish', 'post_category' => [ $old ] ] );
                $input    = $this->submission( $form_id, [ 'post_id' => $post, 'category' => $row[1] ] );
                $response = 'drafts' === $way ? $this->request( 'POST', '/wpuf/v1/forms/' . $form_id . '/drafts', $input ) : $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post, $input );

                $this->assertSame( 200, $response->get_status(), $case . $way . wp_json_encode( $response->get_data() ) );
                $this->assertSame( $row[2], $this->categories( $post ), $case . ', ' . $way );
            }
        }
    }

    /**
     * Unticking every category still clears them.
     */
    public function test_an_edit_can_clear_the_categories() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $form_id = $this->category_form( [], [ 'edit_post_status' => 'publish' ] );
        $old     = self::factory()->category->create();
        $post    = $this->own_post( $form_id, [ 'post_category' => [ $old ] ] );

        $response = $this->request( 'PUT', '/wpuf/v1/forms/' . $form_id . '/submissions/' . $post, $this->submission( $form_id, [ 'category' => '0' ] ) );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertNotContains( $old, $this->categories( $post ) );
    }

    /**
     * Save Draft on a live post follows the form's rules for edits: to review when the form sends edits
     * there, else the post stays live and has to pass the form's checks.
     */
    public function test_save_draft_on_a_live_post_follows_the_forms_edit_rules() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );

        $review = $this->form( [ 'edit_post_status' => 'pending' ] );
        $post   = $this->own_post( $review );
        $this->assertSame( 200, $this->request( 'POST', '/wpuf/v1/forms/' . $review . '/drafts', $this->submission( $review, [ 'post_id' => $post ] ) )->get_status() );
        $this->assertSame( 'pending', get_post_status( $post ) );

        foreach ( [ 'publish', '_nochange' ] as $status ) {
            $form = $this->form( [ 'edit_post_status' => $status ] );
            $post = $this->own_post( $form, [ 'post_title' => 'Live' ] );
            $this->assertSame( 400, $this->request( 'POST', '/wpuf/v1/forms/' . $form . '/drafts', $this->submission( $form, [ 'post_id' => $post, 'post_title' => '' ] ) )->get_status(), $status );
            $this->assertSame( 'Live', get_the_title( $post ), $status );
            $this->assertSame( 200, $this->request( 'POST', '/wpuf/v1/forms/' . $form . '/drafts', $this->submission( $form, [ 'post_id' => $post ] ) )->get_status(), $status );
            $this->assertSame( 'publish', get_post_status( $post ), $status );
        }

        // A post waiting for review is never published by Save Draft.
        $form = $this->form( [ 'edit_post_status' => 'publish' ] );
        $post = $this->own_post( $form, [ 'post_status' => 'pending' ] );
        $this->request( 'POST', '/wpuf/v1/forms/' . $form . '/drafts', $this->submission( $form, [ 'post_id' => $post ] ) );
        $this->assertSame( 'pending', get_post_status( $post ) );
    }
}

/**
 * A field type another plugin adds (class outside WPUF).
 */
class Acme_Color_Field extends \WeDevs\Wpuf\Fields\Form_Field_Text {

    public function render( $field_settings, $form_id, $type = 'post', $post_id = null ) {
        echo '<li class="acme-color-picker"><input name="acme_color" type="color"></li>';
    }
}
