<?php
/**
 * Who may save a new draft: only through a published post form with Save Draft on, and
 * with one of its roles on a role based form. REST draft route (new UI) and the classic handler.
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
                [ 'post_permission' => 'role_base', 'roles' => [ 'editor' ], 'draft_post' => 'true' ]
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

    private function classic_draft( array $extra = [] ) {
        $_POST    = array_merge( $this->values(), [ '_wpnonce' => wp_create_nonce( 'wpuf_form_add' ) ], $extra );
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

    /**
     * The nonce belongs to no form: a page, a registration form or a missing id is refused in both UIs.
     */
    public function test_a_draft_needs_a_post_form() {
        $page    = self::factory()->post->create( [ 'post_type' => 'page' ] );
        $profile = wpuf_create_sample_form( 'Registration', 'wpuf_profile' );

        foreach ( [ 'subscriber', 'editor' ] as $role ) {
            wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );

            foreach ( [ $page, $profile, 99999999, 0 ] as $id ) {
                $this->form_id = $id;

                $this->assertSame( $id ? 404 : 400, $this->rest_draft()->get_status(), "$role $id" );
                $this->assertSame( 'wpuf_draft_invalid_form', wpuf()->platform()->get( \WeDevs\Wpuf\Frontend\Forms\Submission_Service::class )->draft( $this->values() )->get_error_code(), "$role $id" );
                $this->assertSame( 'Invalid form.', $this->classic_draft()['data']['message'], "$role $id" );
            }
        }

        $this->assertSame( [], $this->drafts() );
    }

    /**
     * Save Draft off (or never saved) in the form: no new draft; a draft already made stays editable.
     */
    public function test_a_new_draft_needs_the_forms_save_draft_setting() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
        $settings = (array) wpuf_get_form_settings( $this->form_id );

        foreach ( [ 'false', null ] as $value ) {
            unset( $settings['draft_post'] );
            update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( $settings, array_filter( [ 'draft_post' => $value ] ) ) );

            $this->assertSame( 403, $this->rest_draft()->get_status() );
            $this->assertSame( 'This form does not save drafts.', $this->classic_draft()['data']['message'] );
        }

        $this->assertSame( [], $this->drafts() );

        $post = self::factory()->post->create( [ 'post_author' => get_current_user_id(), 'post_status' => 'draft', 'post_title' => 'mine' ] );
        update_post_meta( $post, '_wpuf_form_id', $this->form_id );

        $this->assertTrue( $this->classic_draft( [ 'post_id' => $post ] )['success'] );
        $this->assertSame( 'Draft title', get_the_title( $post ) );
    }

    /**
     * An unpublished form saves no drafts, except for an admin who tests it.
     */
    public function test_an_unpublished_form_saves_no_drafts() {
        ( new \WeDevs\Wpuf\Admin\Forms\Admin_Form() )->register_post_type();
        update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $this->form_id ), [ 'post_permission' => 'everyone' ] ) );
        wp_update_post( [ 'ID' => $this->form_id, 'post_status' => 'draft' ] );

        foreach ( [ 'subscriber', 'editor' ] as $role ) {
            wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
            $this->assertSame( 404, $this->rest_draft()->get_status(), $role );
            $this->assertSame( 'Invalid form.', $this->classic_draft()['data']['message'], $role );
        }

        $this->assertSame( [], $this->drafts() );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertSame( 200, $this->rest_draft()->get_status() );
        $this->assertTrue( $this->classic_draft()['success'] );

        unregister_post_type( 'wpuf_forms' );
        unregister_post_type( 'wpuf_profile' );
    }

    /**
     * Classic UI: an own post no form made passes the form's role rule too, and a draft saved into
     * it does not tie it to the form (the next submit would count as an edit).
     */
    public function test_a_classic_draft_into_an_own_post_passes_the_rules_and_is_not_tied_to_the_form() {
        foreach ( [ 'author' => 'mine', 'editor' => 'Draft title' ] as $role => $title ) {
            $user = self::factory()->user->create( [ 'role' => $role ] );
            $post = self::factory()->post->create( [ 'post_author' => $user, 'post_status' => 'draft', 'post_title' => 'mine' ] );
            wp_set_current_user( $user );

            $this->assertSame( 'editor' === $role, $this->classic_draft( [ 'post_id' => $post ] )['success'], $role );
            $this->assertSame( $title, get_the_title( $post ), $role );
            $this->assertSame( '', get_post_meta( $post, '_wpuf_form_id', true ), $role );
        }
    }

    /**
     * Classic UI: Save Draft sends a live post to review when the form does so with edits, and keeps the
     * categories the form may not change.
     */
    public function test_a_classic_draft_on_a_live_post_follows_the_forms_edit_rules() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
        update_post_meta( $this->form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $this->form_id ), [ 'edit_post_status' => 'pending' ] ) );
        $offered = self::factory()->category->create();
        $old     = self::factory()->category->create( [ 'name' => 'Staff Only' ] );
        wpuf_legacy_insert_form_field( $this->form_id, [ 'template' => 'taxonomy', 'input_type' => 'taxonomy', 'name' => 'category', 'type' => 'checkbox', 'label' => 'Category', 'is_meta' => 'no', 'required' => 'no', 'css' => '', 'exclude_type' => 'include', 'exclude' => [ $offered ] ], null, 20 );

        $post = self::factory()->post->create( [ 'post_author' => get_current_user_id(), 'post_category' => [ $old ] ] );
        update_post_meta( $post, '_wpuf_form_id', $this->form_id );

        $this->assertTrue( $this->classic_draft( [ 'post_id' => $post, 'category' => [ (string) $old, (string) $offered ] ] )['success'] );
        $this->assertSame( 'pending', get_post_status( $post ) );
        $this->assertEqualSets( [ $old, $offered ], wp_get_post_categories( $post ) );

        $new = self::factory()->post->create( [ 'post_author' => get_current_user_id(), 'post_status' => 'draft', 'post_category' => [ $offered ] ] );
        update_post_meta( $new, '_wpuf_form_id', $this->form_id );
        $this->classic_draft( [ 'post_id' => $new, 'category' => 'Staff Only' ] );
        $this->assertSame( [ $offered ], wp_get_post_categories( $new ), 'a term sent by name' );
    }
}
