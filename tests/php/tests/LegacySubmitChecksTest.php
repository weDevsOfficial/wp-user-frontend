<?php
/**
 * The classic submit handler runs the server-side field checks and edits a
 * post only with the form that made it, as the new handler does.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Legacy\Frontend\Frontend_Form_Ajax;

class LegacySubmitChecksTest extends WP_Ajax_UnitTestCase {

    private $container;

    private $saved_ajax;

    public function set_up() {
        parent::set_up();

        // A classic site answers through the classic Ajax service (init_ajax()).
        $this->container = new ReflectionProperty( wpuf(), 'container' );
        $this->container->setAccessible( true );
        $services         = $this->container->getValue( wpuf() );
        $this->saved_ajax = $services['ajax'] ?? null;
        $services['ajax'] = \WeDevs\Wpuf\Legacy\Bootstrap::ajax();
        $this->container->setValue( wpuf(), $services );
    }

    public function tear_down() {
        $services = $this->container->getValue( wpuf() );

        if ( null === $this->saved_ajax ) {
            unset( $services['ajax'] );
        } else {
            $services['ajax'] = $this->saved_ajax;
        }

        $this->container->setValue( wpuf(), $services );
        $_POST    = [];
        $_REQUEST = [];
        parent::tear_down();
    }

    private function form( array $fields = [] ) {
        $form_id = wpuf_create_sample_form( 'Classic Form', 'wpuf_forms' );

        update_post_meta( $form_id, 'wpuf_form_settings', array_merge( (array) wpuf_get_form_settings( $form_id ), [ 'post_status' => 'publish', 'edit_post_status' => '_nochange' ] ) );

        foreach ( $fields as $order => $field ) {
            wpuf_legacy_insert_form_field( $form_id, $field, null, 100 + $order );
        }

        return $form_id;
    }

    private function submit( array $post ) {
        $_POST    = array_merge(
            [
                '_wpnonce'     => wp_create_nonce( 'wpuf_form_add' ),
                'post_title'   => 'Classic post',
                'post_content' => 'Body',
                'page_id'      => 0,
            ],
            $post
        );
        $_REQUEST = $_POST;

        $this->_last_response = '';
        $level                = ob_get_level();

        try {
            // The test case's wp_die handler moves this buffer into _last_response.
            ob_start();
            ( new Frontend_Form_Ajax() )->submit_post();
        } catch ( WPAjaxDieContinueException $e ) {
            unset( $e );
        } catch ( WPAjaxDieStopException $e ) {
            unset( $e );
        }

        if ( ob_get_level() > $level ) {
            $this->_last_response .= ob_get_clean();
        }

        return json_decode( $this->_last_response, true );
    }

    private function error( $response ) {
        return isset( $response['data']['error'] ) ? $response['data']['error'] : ( $response['error'] ?? '' );
    }

    /**
     * What the classic handler stores for a subscriber's content.
     */
    private function stored_content( $content ) {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        kses_init();

        $this->submit( [ 'form_id' => $this->form(), 'post_title' => 'Shortcodes', 'post_content' => wp_slash( $content ) ] );

        $posts = get_posts( [ 'post_type' => 'any', 'post_status' => 'any', 'title' => 'Shortcodes' ] );
        $this->assertCount( 1, $posts, $this->_last_response );

        return $posts[0]->post_content;
    }

    public function test_shortcodes_hidden_in_block_markup_do_not_run() {
        add_shortcode(
            'e2etest', function () {
                return 'SHORTCODE_RAN';
            }
        );

        $html = apply_filters( 'the_content', $this->stored_content( 'Text <!-- wp:search {"label":"[e2etest]"} /--> [e2e<!-- wp:spacer-x /-->test]' ) );
        remove_shortcode( 'e2etest' );

        $this->assertStringNotContainsString( 'SHORTCODE_RAN', $html );
        $this->assertStringContainsString( 'e2etest', $html, 'the text itself is still shown' );
    }

    public function test_wpuf_shortcodes_the_ajax_request_did_not_register_are_removed() {
        global $shortcode_tags;
        $registered = $shortcode_tags;
        unset( $shortcode_tags['wpuf_dashboard'], $shortcode_tags['wpuf-login'], $shortcode_tags['wpuf_form'] );

        $stored         = $this->stored_content( 'A [wpuf_dashboard] B [wpuf-login] C [wpuf_[wpuf-login]form id="1"] D' );
        $shortcode_tags = $registered; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back.

        $this->assertStringNotContainsString( 'wpuf', $stored );
        $this->assertFalse( has_filter( 'strip_shortcodes_tagnames', 'wpuf_add_own_shortcode_tagnames' ) );
    }

    public function test_required_field_is_checked_on_the_server() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $form_id = $this->form(
            [
                [
                    'input_type' => 'text',
                    'template'   => 'text_field',
                    'name'       => 'colour',
                    'label'      => 'Colour',
                    'is_meta'    => 'yes',
                    'required'   => 'yes',
                    'wpuf_cond'  => [ 'condition_status' => 'no' ],
                ],
            ]
        );

        $response = $this->submit( [ 'form_id' => $form_id ] );
        $this->assertFalse( $response['success'] );
        $this->assertSame( 'Colour is required.', $this->error( $response ) );
        $this->assertSame( [], get_posts( [ 'title' => 'Classic post', 'post_status' => 'any' ] ) );

        $response = $this->submit( [ 'form_id' => $form_id, 'colour' => 'Blue' ] );
        $this->assertTrue( $response['success'], $this->_last_response );
    }

    public function test_edit_needs_the_form_that_made_the_post() {
        $author  = self::factory()->user->create( [ 'role' => 'author' ] );
        $form_a  = $this->form();
        $form_b  = $this->form();
        $post_id = self::factory()->post->create( [ 'post_author' => $author, 'post_title' => 'Mine' ] );
        update_post_meta( $post_id, '_wpuf_form_id', $form_a );
        wp_set_current_user( $author );

        $response = $this->submit( [ 'form_id' => $form_b, 'post_id' => $post_id, 'post_title' => 'Changed' ] );
        $this->assertFalse( $response['success'] );
        $this->assertSame( 'Invalid form.', $this->error( $response ) );
        $this->assertSame( 'Mine', get_the_title( $post_id ) );

        $response = $this->submit( [ 'form_id' => $form_a, 'post_id' => $post_id, 'post_title' => 'Changed' ] );
        $this->assertTrue( $response['success'], $this->_last_response );
        $this->assertSame( 'Changed', get_the_title( $post_id ) );
    }

    /**
     * A form without a content or excerpt field leaves them alone on an edit; one that has the field changes it.
     */
    public function test_an_edit_keeps_the_columns_the_form_has_no_field_for() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $form_id = $this->form();
        $post_id = self::factory()->post->create( [ 'post_author' => $user, 'post_title' => 'Old', 'post_content' => 'Kept "text"', 'post_excerpt' => 'Kept\\excerpt' ] );
        update_post_meta( $post_id, '_wpuf_form_id', $form_id );
        $edit = [ 'form_id' => $form_id, 'post_id' => $post_id, 'post_title' => 'New', 'post_content' => 'Changed' ];

        $this->submit( $edit );
        $this->assertSame( [ 'New', 'Changed' ], [ get_post( $post_id )->post_title, get_post( $post_id )->post_content ] );
        $excerpt = get_post( $post_id )->post_excerpt;
        $this->assertNotSame( '', $excerpt );

        // The content field is taken off the form.
        foreach ( get_children( [ 'post_parent' => $form_id, 'post_type' => 'wpuf_input' ] ) as $input ) {
            if ( false !== strpos( $input->post_content, 'post_content' ) ) {
                wp_delete_post( $input->ID, true );
            }
        }
        clean_post_cache( $form_id );

        $this->submit( [ 'post_title' => 'Newer', 'post_content' => 'Sent anyway' ] + $edit );
        $this->assertSame( [ 'Newer', 'Changed', $excerpt ], [ get_post( $post_id )->post_title, get_post( $post_id )->post_content, get_post( $post_id )->post_excerpt ] );
    }

    /**
     * An Ajax category that holds a term the form no longer offers can be saved: it is one the post has.
     */
    public function test_an_edit_with_a_term_no_longer_offered_is_saved() {
        $user = self::factory()->user->create( [ 'role' => 'author' ] );
        wp_set_current_user( $user );
        $books   = self::factory()->category->create( [ 'name' => 'Books' ] );
        $staff   = self::factory()->category->create( [ 'name' => 'Staff' ] );
        $form_id = $this->form( [ [ 'template' => 'taxonomy', 'input_type' => 'taxonomy', 'name' => 'category', 'type' => 'ajax', 'label' => 'Category', 'is_meta' => 'no', 'required' => 'no', 'css' => '', 'wpuf_cond' => null, 'exclude_type' => 'include', 'exclude' => [ $books ] ] ] );
        $post_id = self::factory()->post->create( [ 'post_author' => $user, 'post_category' => [ $staff ] ] );
        update_post_meta( $post_id, '_wpuf_form_id', $form_id );
        $edit = [ 'form_id' => $form_id, 'post_id' => $post_id, 'category' => 'Staff, Books' ];

        $this->assertSame( '', $this->error( $this->submit( $edit ) ) );
        $this->assertEqualSets( [ $books, $staff ], wp_get_post_categories( $post_id ) );
        $this->assertNotSame( '', $this->error( $this->submit( [ 'category' => 'Uncategorized' ] + $edit ) ), 'still not offered' );
    }

    public function test_an_unpublished_form_takes_no_new_entries() {
        $form_id = $this->form();
        wp_update_post( [ 'ID' => $form_id, 'post_status' => 'draft' ] );
        $author = self::factory()->user->create( [ 'role' => 'author' ] );
        $post   = self::factory()->post->create( [ 'post_author' => $author, 'post_title' => 'Mine' ] );
        update_post_meta( $post, '_wpuf_form_id', $form_id );
        wp_set_current_user( $author );

        $this->assertSame( 'Your selected form is no longer available.', $this->error( $this->submit( [ 'form_id' => $form_id ] ) ) );
        $this->assertSame( [], get_posts( [ 'title' => 'Classic post', 'post_status' => 'any' ] ) );

        $response = $this->submit( [ 'form_id' => $form_id, 'post_id' => $post, 'post_title' => 'Changed' ] );
        $this->assertTrue( $response['success'], 'a post it made stays editable: ' . $this->_last_response );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $response = $this->submit( [ 'form_id' => $form_id ] );
        $this->assertTrue( $response['success'], $this->_last_response );
    }

    public function test_negative_store_price_is_refused_before_saving() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
        $form_id = $this->form(
            [
                [
                    'input_type' => 'numeric_text',
                    'template'   => 'numeric_text_field',
                    'name'       => 'edd_price',
                    'label'      => 'Price',
                    'is_meta'    => 'yes',
                    'required'   => 'yes',
                    'wpuf_cond'  => [ 'condition_status' => 'no' ],
                ],
            ]
        );

        $response = $this->submit( [ 'form_id' => $form_id, 'edd_price' => '-30' ] );
        $this->assertFalse( $response['success'] );
        $this->assertSame( 'Please enter a price of 0 or more.', $this->error( $response ) );
        $this->assertSame( [], get_posts( [ 'title' => 'Classic post', 'post_status' => 'any' ] ) );

        $response = $this->submit( [ 'form_id' => $form_id, 'edd_price' => '30' ] );
        $this->assertTrue( $response['success'], $this->_last_response );
    }
}
