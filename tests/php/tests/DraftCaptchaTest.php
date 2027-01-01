<?php
/**
 * A draft saved with Save Draft and then submitted is a new submission: the
 * captcha is shown on its form and checked on its first Submit, in the new
 * submit handler and the classic one. Editing a published post asks for no
 * captcha, as before (#1848).
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\Http\Submission_Context;

class DraftCaptchaTest extends WP_UnitTestCase {

    private $form_id;

    private $user_id;

    public function set_up() {
        parent::set_up();

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );

        $this->form_id = wpuf_create_sample_form( 'Draft Captcha Form', 'wpuf_forms' );
        update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $this->form_id ), [ 'draft_post' => 'true' ] ) );

        self::factory()->post->create(
            [
                'post_type'    => 'wpuf_input',
                'post_parent'  => $this->form_id,
                'post_status'  => 'publish',
                'menu_order'   => 99,
                'post_content' => maybe_serialize(
                    [
                        'input_type'     => 'recaptcha',
                        'template'       => 'recaptcha',
                        'recaptcha_type' => 'enable_no_captcha',
                        'label'          => 'Spam Protection',
                        'name'           => 'recaptcha',
                        'is_meta'        => 'no',
                        'id'             => 99,
                    ]
                ),
            ]
        );

        update_option( 'wpuf_general', [ 'admin_ui' => 'new', 'recaptcha_public' => 'pub', 'recaptcha_private' => 'priv' ] );
        add_filter( 'pre_http_request', [ $this, 'captcha_fails' ] );

        $this->user_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $this->user_id );
    }

    public function tear_down() {
        remove_filter( 'pre_http_request', [ $this, 'captcha_fails' ] );
        delete_option( 'wpuf_general' );

        parent::tear_down();
    }

    public function captcha_fails() {
        return [
            'body'     => wp_json_encode( [ 'success' => false ] ),
            'response' => [ 'code' => 200 ],
        ];
    }

    private function values( array $extra = [] ) {
        return array_merge(
            [
                'form_id'      => $this->form_id,
                'post_title'   => 'Draft title',
                'post_content' => 'Body',
                'page_id'      => 0,
                'wpuf_nonce'   => wp_create_nonce( 'wpuf_form_add' ),
            ],
            $extra
        );
    }

    private function request( $method, $path, array $params ) {
        $request = new WP_REST_Request( $method, $path );

        foreach ( $params as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return rest_do_request( $request );
    }

    /**
     * Save Draft (no captcha asked) and return the draft id.
     */
    private function saved_draft() {
        $response = $this->request( 'POST', '/wpuf/v1/forms/' . $this->form_id . '/drafts', $this->values() );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

        return (int) $response->get_data()['post_id'];
    }

    private function classic_submit( array $values ) {
        return Submission_Context::run(
            $values,
            function () {
                return ( new \WeDevs\Wpuf\Legacy\Frontend\Frontend_Form_Ajax() )->submit_post();
            }
        );
    }

    public function test_saved_draft_first_submit_without_captcha_is_refused_on_the_rest_route() {
        $draft_id = $this->saved_draft();
        $response = $this->request( 'PUT', '/wpuf/v1/forms/' . $this->form_id . '/submissions/' . $draft_id, $this->values( [ 'post_id' => $draft_id ] ) );

        $this->assertSame( 400, $response->get_status() );
        $this->assertSame( 'draft', get_post_status( $draft_id ) );
    }

    public function test_saved_draft_first_submit_without_captcha_is_refused_by_the_classic_handler() {
        $draft_id = $this->saved_draft();
        $result   = $this->classic_submit( $this->values( [ 'post_id' => $draft_id ] ) );

        $this->assertWPError( $result );
        $this->assertSame( 'Empty reCaptcha Field', $result->get_error_message() );
        $this->assertSame( 'draft', get_post_status( $draft_id ) );
    }

    public function test_published_post_edit_asks_for_no_captcha() {
        $post_id = $this->saved_draft();

        // Published later: the leftover draft flag does not make it new again.
        wp_update_post( [ 'ID' => $post_id, 'post_status' => 'publish' ] );

        $response = $this->request( 'PUT', '/wpuf/v1/forms/' . $this->form_id . '/submissions/' . $post_id, $this->values( [ 'post_id' => $post_id, 'post_title' => 'Edited' ] ) );

        $this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
        $this->assertSame( 'Edited', get_post( $post_id )->post_title );

        // The classic handler gets past the captcha to the update validation.
        $past = function () {
            return 'past the captcha';
        };
        add_filter( 'wpuf_update_post_validate', $past );
        $result = $this->classic_submit( $this->values( [ 'post_id' => $post_id ] ) );
        remove_filter( 'wpuf_update_post_validate', $past );

        $this->assertWPError( $result );
        $this->assertSame( 'past the captcha', $result->get_error_message() );
    }

    public function test_edit_schema_shows_the_captcha_only_for_a_saved_draft() {
        $draft_id = $this->saved_draft();
        $schema   = function ( $post_id ) {
            $data = $this->request( 'GET', '/wpuf/v1/forms/' . $this->form_id . '/schema', [ 'post_id' => $post_id ] )->get_data();

            return wp_list_pluck( $data['fields'], 'template' );
        };

        $this->assertContains( 'recaptcha', $schema( $draft_id ), 'a saved draft not submitted yet shows the captcha' );
        $this->assertTrue( wpuf_is_draft_pending( $draft_id ) );

        wp_update_post( [ 'ID' => $draft_id, 'post_status' => 'publish' ] );

        $this->assertNotContains( 'recaptcha', $schema( $draft_id ), 'a published post edit shows none' );
        $this->assertFalse( wpuf_is_draft_pending( $draft_id ) );
    }
}
