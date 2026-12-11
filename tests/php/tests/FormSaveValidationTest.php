<?php
/**
 * The builder save refuses a form it would break (empty name, a custom field
 * without a meta key, a meta key shared by two fields, a registration form
 * without the e-mail field), and still re-saves a form stored with that
 * problem before.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Builder\FormSave;

class FormSaveValidationTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
    }

    private function form( $type = 'wpuf_forms', array $fields = [], $title = 'Form' ) {
        $form_id = self::factory()->post->create( [ 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title ] );
        update_post_meta( $form_id, 'wpuf_form_settings', [ 'submit_text' => 'Submit' ] );

        foreach ( $fields as $order => $field ) {
            self::factory()->post->create(
                [
                    'post_type'    => 'wpuf_input',
                    'post_status'  => 'publish',
                    'post_parent'  => $form_id,
                    'menu_order'   => $order,
                    'post_content' => maybe_serialize( $field ),
                ]
            );
        }

        return $form_id;
    }

    private function save( $form_id, array $fields, $title = 'Form' ) {
        $form_data = [
            'wpuf_form_id'      => $form_id,
            'form_settings_key' => 'wpuf_form_settings',
            'post_title'        => $title,
        ];

        return ( new FormSave() )->save(
            [
                'form_fields'   => wp_json_encode( $fields ),
                'notifications' => '[]',
                'settings'      => wp_json_encode( [ 'submit_text' => 'Submit' ] ),
                'touched'       => '1',
            ],
            $form_data
        );
    }

    private function code( $result ) {
        return is_wp_error( $result ) ? $result->get_error_code() : 'saved';
    }

    private function text( $name, $label = 'Text' ) {
        return [ 'template' => 'text_field', 'input_type' => 'text', 'is_meta' => 'yes', 'name' => $name, 'label' => $label ];
    }

    public function test_empty_name_is_refused_unless_stored_empty() {
        $form_id = $this->form();
        $this->assertSame( 'wpuf_form_title_required', $this->code( $this->save( $form_id, [], '  ' ) ) );

        $old = $this->form( 'wpuf_forms', [], '' );
        $this->assertSame( 'saved', $this->code( $this->save( $old, [], '' ) ) );
    }

    public function test_missing_meta_key_is_refused_unless_stored_so() {
        $form_id = $this->form();
        $result  = $this->save( $form_id, [ $this->text( '', 'Phone' ) ] );
        $this->assertSame( 'wpuf_form_meta_key_required', $this->code( $result ) );
        $this->assertStringContainsString( 'Phone', $result->get_error_message() );

        // Captchas store nothing: no key needed.
        $this->assertSame( 'saved', $this->code( $this->save( $form_id, [ [ 'template' => 'recaptcha', 'is_meta' => 'yes', 'name' => '' ] ] ) ) );

        $old = $this->form( 'wpuf_forms', [ $this->text( '', 'Phone' ) ] );
        $this->assertSame( 'saved', $this->code( $this->save( $old, [ $this->text( '', 'Phone' ) ] ) ) );
        $this->assertSame( 'wpuf_form_meta_key_required', $this->code( $this->save( $old, [ $this->text( '', 'Phone' ), $this->text( '', 'Fax' ) ] ) ) );
    }

    public function test_duplicate_meta_keys_are_refused_in_columns_and_repeats_unless_stored_so() {
        $form_id = $this->form();
        $column  = [ 'template' => 'column_field', 'is_meta' => 'no', 'inner_fields' => [ 'column-1' => [ $this->text( 'PHONE', 'Mobile' ) ], 'column-2' => [] ] ];
        $result  = $this->save( $form_id, [ $this->text( 'phone', 'Phone' ), $column ] );
        $this->assertSame( 'wpuf_form_meta_key_duplicate', $this->code( $result ) );
        $this->assertStringContainsString( 'Phone, Mobile', $result->get_error_message() );

        $repeat = [ 'template' => 'repeat_field', 'is_meta' => 'yes', 'name' => 'items', 'label' => 'Items', 'inner_fields' => [ $this->text( 'a', 'A' ), $this->text( 'a', 'B' ) ] ];
        $this->assertSame( 'wpuf_form_meta_key_duplicate', $this->code( $this->save( $form_id, [ $repeat ] ) ) );

        // The same key in a repeat field and on the form: separate groups.
        $repeat['inner_fields'] = [ $this->text( 'phone', 'A' ) ];
        $this->assertSame( 'saved', $this->code( $this->save( $form_id, [ $this->text( 'phone', 'Phone' ), $repeat ] ) ) );

        $old = $this->form( 'wpuf_forms', [ $this->text( 'phone', 'Phone' ), $this->text( 'phone', 'Mobile' ) ] );
        $this->assertSame( 'saved', $this->code( $this->save( $old, [ $this->text( 'phone', 'Phone' ), $this->text( 'phone', 'Mobile' ) ] ) ) );
        $this->assertSame( 'wpuf_form_meta_key_duplicate', $this->code( $this->save( $old, [ $this->text( 'phone', 'Phone' ), $this->text( 'phone', 'Mobile' ), $this->text( 'phone', 'Fax' ) ] ) ) );
    }

    public function test_registration_form_needs_the_email_field_unless_stored_without() {
        $email = [ 'template' => 'user_email', 'input_type' => 'email', 'is_meta' => 'no', 'name' => 'user_email', 'label' => 'E-mail' ];
        $login = [ 'template' => 'user_login', 'input_type' => 'text', 'is_meta' => 'no', 'name' => 'user_login', 'label' => 'Username' ];

        $new = $this->form( 'wpuf_profile' );
        $this->assertSame( 'wpuf_form_email_required', $this->code( $this->save( $new, [ $login ] ) ) );
        $this->assertSame( 'saved', $this->code( $this->save( $new, [ [ 'template' => 'column_field', 'is_meta' => 'no', 'inner_fields' => [ 'column-1' => [ $email ] ] ] ] ) ) );

        $with = $this->form( 'wpuf_profile', [ $email, $login ] );
        $this->assertSame( 'wpuf_form_email_required', $this->code( $this->save( $with, [ $login ] ) ) );

        $old = $this->form( 'wpuf_profile', [ $login ] );
        $this->assertSame( 'saved', $this->code( $this->save( $old, [ $login ] ) ) );

        // A post form without a title field still saves (the builder only warns).
        $this->assertSame( 'saved', $this->code( $this->save( $this->form(), [ $this->text( 'price' ) ] ) ) );
    }

    /**
     * A Custom HTML field keeps scripts only when the admin who saves the
     * form may post unfiltered HTML; for anyone else (a multisite sub-site
     * admin, a role given the WPUF admin role) the markup is cleaned as
     * WordPress cleans their posts.
     */
    public function test_custom_html_keeps_scripts_only_for_users_who_may_post_unfiltered_html() {
        $html  = [ 'template' => 'custom_html', 'input_type' => 'html', 'is_meta' => 'no', 'name' => 'intro', 'label' => 'Intro', 'html' => '<p>Hi</p><script>alert(1)</script>' ];
        $saved = function () use ( $html ) {
            $form_id = $this->form();
            $this->assertSame( 'saved', $this->code( $this->save( $form_id, [ $html ] ) ) );

            return wpuf_get_form_fields( $form_id )[0]['html'];
        };

        $this->assertStringContainsString( '<script>', $saved(), 'single-site admin' );

        $deny = function ( $caps, $cap ) {
            return 'unfiltered_html' === $cap ? [ 'do_not_allow' ] : $caps;
        };
        add_filter( 'map_meta_cap', $deny, 10, 2 );
        $cleaned = $saved();
        remove_filter( 'map_meta_cap', $deny, 10 );

        $this->assertStringContainsString( '<p>Hi</p>', $cleaned );
        $this->assertStringNotContainsString( '<script', $cleaned );
    }
}
