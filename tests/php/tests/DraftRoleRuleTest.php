<?php
/**
 * Save Draft on a role based form: a new draft needs one of the form's roles,
 * as a submission does. REST draft route (new UI) and the classic handler.
 *
 * @package WP_User_Frontend
 */

class DraftRoleRuleTest extends WP_Ajax_UnitTestCase {

    private $form_id;

    public function set_up() {
        parent::set_up();

        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init' );

        $this->form_id = wpuf_create_sample_form( 'Role Draft Form', 'wpuf_forms' );

        update_post_meta(
            $this->form_id,
            'wpuf_form_settings',
            array_merge(
                (array) wpuf_get_form_settings( $this->form_id ),
                [ 'post_permission' => 'role_base', 'roles' => [ 'editor' ] ]
            )
        );
    }

    public function tear_down() {
        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    private function values() {
        return [
            'form_id'      => $this->form_id,
            'post_title'   => 'Draft title',
            'post_content' => 'Body',
            'page_id'      => 0,
            'wpuf_nonce'   => wp_create_nonce( 'wpuf_form_add' ),
        ];
    }

    private function rest_draft() {
        $request = new WP_REST_Request( 'POST', '/wpuf/v1/forms/' . $this->form_id . '/drafts' );

        foreach ( $this->values() as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return rest_do_request( $request );
    }

    private function classic_draft() {
        $_POST    = array_merge( $this->values(), [ '_wpnonce' => wp_create_nonce( 'wpuf_form_add' ) ] );
        $_REQUEST = $_POST;

        $this->_last_response = '';
        ob_start(); // The ajax die handler collects it into _last_response.

        // The classic handler exits after a saved draft: stop it right after the insert.
        $saved = function ( $post_id ) {
            throw new RuntimeException( (string) $post_id );
        };
        add_action( 'wpuf_draft_post_after_insert', $saved );

        try {
            ( new ReflectionClass( \WeDevs\Wpuf\Legacy\Frontend\Frontend_Form::class ) )->newInstanceWithoutConstructor()->draft_post();
        } catch ( WPAjaxDieContinueException $e ) {
            unset( $e );
        } catch ( RuntimeException $e ) {
            ob_end_clean();
            remove_action( 'wpuf_draft_post_after_insert', $saved );

            return [ 'success' => true ];
        }

        remove_action( 'wpuf_draft_post_after_insert', $saved );

        return json_decode( $this->_last_response, true );
    }

    private function drafts() {
        return get_posts( [ 'post_type' => 'post', 'post_status' => 'any', 'title' => 'Draft title', 'fields' => 'ids' ] );
    }

    public function test_user_without_the_role_cannot_save_a_new_draft() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

        $this->assertSame( 403, $this->rest_draft()->get_status() );
        $this->assertFalse( $this->classic_draft()['success'] );
        $this->assertSame( [], $this->drafts() );
    }

    public function test_user_with_the_role_saves_a_draft() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

        $this->assertLessThan( 300, $this->rest_draft()->get_status() );
        $this->assertTrue( $this->classic_draft()['success'] );
        $this->assertCount( 2, $this->drafts() );
    }
}
