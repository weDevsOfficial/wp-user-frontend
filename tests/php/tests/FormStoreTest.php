<?php
/**
 * Form and field stores (task 2.4a): the stores store the same bytes the
 * pre-store writers stored, and keep their hooks.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Admin\Forms\Admin_Form_Builder;
use WeDevs\Wpuf\Platform\Stores\FieldStore;
use WeDevs\Wpuf\Platform\Stores\FormStore;
use WeDevs\Wpuf\Platform\Stores\Normalizers;

/**
 * @covers \WeDevs\Wpuf\Platform\Stores\FormStore
 * @covers \WeDevs\Wpuf\Platform\Stores\FieldStore
 * @covers \WeDevs\Wpuf\Platform\Stores\Normalizers
 */
class FormStoreTest extends WP_UnitTestCase {

    use WPUF_Form_Snapshot;

    /**
     * Form store under test.
     *
     * @var FormStore
     */
    private $store;

    public function set_up() {
        parent::set_up();
        $this->store = new FormStore( new FieldStore() );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
    }

    private function new_form( $post_type = 'wpuf_forms' ) {
        return self::factory()->post->create( [ 'post_type' => $post_type, 'post_status' => 'draft', 'post_title' => 'Old title' ] );
    }

    /**
     * A builder payload with a new field, an edited stored field, a removed
     * field, slashes, quotes and unicode.
     */
    private function payload( $form_id, $kept_id ) {
        return [
            'form_id'           => $form_id,
            'post_title'        => 'Form "A" \\ ü',
            'form_fields'       => [
                [ 'id' => 123, 'is_new' => true, 'template' => 'text_field', 'label' => 'It\\\'s "new" ü', 'name' => 'text', 'read_only' => false ],
                [ 'id' => $kept_id, 'template' => 'textarea_field', 'label' => 'Kept \\d+', 'name' => 'kept', 'default' => '<b>x</b>' ],
            ],
            'form_settings'     => [ 'submit_text' => 'Go', 'notification' => [ 'new' => 'on', 'edit' => 'on' ], 'notification_edit' => 'on' ],
            'form_settings_key' => 'wpuf_form_settings',
            'notifications'     => [],
            'integrations'      => null,
        ];
    }

    private function seed_fields( $form_id ) {
        $kept    = wpuf_legacy_insert_form_field( $form_id, [ 'template' => 'textarea_field', 'label' => 'Kept' ], null, 0 );
        $removed = wpuf_legacy_insert_form_field( $form_id, [ 'template' => 'email_address', 'label' => 'Gone' ], null, 1 );

        return [ $kept, $removed ];
    }

    public function test_save_keeps_integrations_when_not_sent_and_writes_them_when_sent() {
        $form = $this->new_form();
        update_post_meta( $form, 'integrations', [ 'mailchimp' => [ 'enabled' => 'yes' ] ] );

        $this->store->save( $form, [ 'post_title' => 'T', 'integrations' => null ] );
        $this->assertSame( [ 'mailchimp' => [ 'enabled' => 'yes' ] ], get_post_meta( $form, 'integrations', true ) );

        $this->store->save( $form, [ 'post_title' => 'T', 'integrations' => [ 'x' => 1 ] ] );
        $this->assertSame( [ 'x' => 1 ], get_post_meta( $form, 'integrations', true ) );
    }

    public function test_save_fires_the_hooks_in_order_once() {
        $form  = $this->new_form();
        $calls = [];

        foreach ( [ 'wpuf_before_form_store_save', 'wpuf_form_builder_save_form', 'wpuf_after_form_store_save' ] as $hook ) {
            add_action(
                $hook,
                function ( $id ) use ( &$calls, $hook ) {
                    $calls[] = [ $hook, $id ];
                }
            );
        }

        $this->store->save( $form, [ 'post_title' => 'T' ] );

        $this->assertSame(
            [ [ 'wpuf_before_form_store_save', $form ], [ 'wpuf_form_builder_save_form', $form ], [ 'wpuf_after_form_store_save', $form ] ],
            $calls
        );
    }

    public function test_save_refuses_other_post_types_and_settings_keys() {
        $page   = self::factory()->post->create( [ 'post_type' => 'page' ] );
        $before = $this->snapshot( $page );

        $this->assertSame( 'wpuf_form_invalid_form', $this->store->save( $page, [ 'post_title' => 'x' ] )->get_error_code() );
        $this->assertSame( 'Old title', get_post( $this->new_form() )->post_title );
        $this->assertSame( 'wpuf_form_invalid_settings', $this->store->save( $this->new_form(), [ 'form_settings_key' => '_edit_lock' ] )->get_error_code() );
        $this->assertEmpty( get_post_meta( $page, 'wpuf_form_settings', true ), 'nothing written for a refused save' );

        // The builder save shim writes nothing for a post that is not a form.
        $this->assertSame( [], Admin_Form_Builder::save_form( $this->payload( $page, 0 ) ) );
        $this->assertEquals( $before, $this->snapshot( $page ) );
    }

    public function test_save_keeps_hidden_pro_taxonomy_fields_without_pro() {
        if ( wpuf_is_pro_active() ) {
            $this->markTestSkipped( 'Runs without Pro.' );
        }

        $form   = $this->new_form();
        $hidden = wpuf_legacy_insert_form_field( $form, [ 'input_type' => 'taxonomy', 'name' => 'product_cat', 'template' => 'taxonomy' ], null, 0 );

        $this->store->save( $form, [ 'post_title' => 'T', 'form_fields' => [] ] );

        $this->assertNotNull( get_post( $hidden ), 'a custom taxonomy field the builder does not show is kept' );
    }

    public function test_delete_permanently_removes_fields_only_when_the_form_is_gone() {
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );
        list( $kept ) = $this->seed_fields( $form );

        $this->assertFalse( $this->store->delete_permanently( self::factory()->post->create( [ 'post_type' => 'page' ] ) ), 'other post types refused' );
        $this->assertTrue( $this->store->delete_permanently( $form ) );
        $this->assertNull( get_post( $form ) );
        $this->assertNull( get_post( $kept ) );
    }

    public function test_normalizer_drops_pro_notification_settings_only_without_pro() {
        $settings = [ 'notification_edit' => 'on', 'submit_text' => 'Go', 'notification' => [ 'new' => 'on', 'edit_to' => 'x' ] ];

        $this->assertSame( [ 'submit_text' => 'Go', 'notification' => [ 'new' => 'on' ] ], Normalizers::form_settings( $settings, false ) );
        $this->assertSame( $settings, Normalizers::form_settings( $settings, true ) );
        $this->assertSame( 'raw', Normalizers::form_settings( 'raw', false ) );

        // The settings cleanup strips with the same rule as the pre-store code.
        $inputs = [
            [ 'notification_edit' => 'on', 'notification_edit_body' => 'b', 'submit_text' => 'Go', 'notification' => [ 'new' => 'on', 'edit' => 'on', 'edit_subject' => 's' ] ],
            [ 'notification' => 'not an array' ],
            [],
            'raw',
        ];

        foreach ( $inputs as $input ) {
            $this->assertSame( wpuf_legacy_remove_pro_notification_settings( $input ), Normalizers::form_settings( $input, false ) );
        }
    }

    public function test_registration_user_status_is_filled_like_develops_hidden_input() {
        $this->assertSame( [ 'role' => 'subscriber', 'wpuf_user_status' => 'approved' ], Normalizers::registration_user_status( [ 'role' => 'subscriber' ] ) );
        $this->assertSame( [ 'user_status' => 'on', 'wpuf_user_status' => 'pending' ], Normalizers::registration_user_status( [ 'user_status' => 'on' ] ) );
        $this->assertSame( [ 'user_status' => 'off', 'wpuf_user_status' => 'approved' ], Normalizers::registration_user_status( [ 'user_status' => 'off' ] ) );
        // A stored value stays as it is (templates store 'pending').
        $this->assertSame( [ 'wpuf_user_status' => 'pending' ], Normalizers::registration_user_status( [ 'wpuf_user_status' => 'pending' ] ) );
    }

    public function test_multistep_progressbar_type_is_filled_like_develops_select() {
        $this->assertSame( [ 'enable_multistep' => 'on', 'multistep_progressbar_type' => 'progressive' ], Normalizers::multistep_progressbar_type( [ 'enable_multistep' => 'on' ] ) );
        // A picked value stays; multi-step off adds nothing.
        $this->assertSame( [ 'enable_multistep' => 'on', 'multistep_progressbar_type' => 'step_by_step' ], Normalizers::multistep_progressbar_type( [ 'enable_multistep' => 'on', 'multistep_progressbar_type' => 'step_by_step' ] ) );
        $this->assertSame( [ 'enable_multistep' => 'off' ], Normalizers::multistep_progressbar_type( [ 'enable_multistep' => 'off' ] ) );
        $this->assertSame( [], Normalizers::multistep_progressbar_type( [] ) );
    }

    public function test_post_form_selects_store_develops_first_option() {
        $this->assertSame( [ 'label_position' => 'above', 'choose_payment_option' => 'force_pack_purchase' ], Normalizers::post_form_selects( [] ) );
        // Picked values stay.
        $this->assertSame(
            [ 'label_position' => 'left', 'choose_payment_option' => 'enable_pay_per_post' ],
            Normalizers::post_form_selects( [ 'label_position' => 'left', 'choose_payment_option' => 'enable_pay_per_post' ] )
        );
        $this->assertNull( Normalizers::post_form_selects( null ) );
    }

    public function test_registration_form_selects_store_develops_first_option() {
        $this->assertSame(
            [ 'label_position' => 'above', 'reg_redirect_to' => 'same', 'profile_redirect_to' => 'same' ],
            Normalizers::registration_form_selects( [] )
        );
        $result = Normalizers::registration_form_selects( [ 'reg_redirect_to' => 'url', 'label_position' => 'left' ] );
        $this->assertSame( 'url', $result['reg_redirect_to'] );
        $this->assertSame( 'left', $result['label_position'] );
        $this->assertSame( 'same', $result['profile_redirect_to'] );
        $this->assertNull( Normalizers::registration_form_selects( null ) );
    }

    public function test_post_expiration_stores_the_values_the_builder_shows() {
        $shown = [
            'enable_post_expiration'  => 'on',
            'expiration_time_value'   => '7',
            'expiration_time_type'    => 'day',
            'expired_post_status'     => 'draft',
            'post_expiration_message' => '',
        ];

        $this->assertSame( [ 'expiration_settings' => $shown ], Normalizers::post_expiration( [] ) );

        // Edited and stored values stay, only missing keys are filled.
        $result = Normalizers::post_expiration(
            [
                'expiration_settings' => [
                    'enable_post_expiration'    => 'off',
                    'expiration_time_value'     => '3',
                    'enable_mail_after_expired' => 'on',
                ],
            ]
        );
        $this->assertSame( 'off', $result['expiration_settings']['enable_post_expiration'] );
        $this->assertSame( '3', $result['expiration_settings']['expiration_time_value'] );
        $this->assertSame( 'on', $result['expiration_settings']['enable_mail_after_expired'] );
        $this->assertSame( 'day', $result['expiration_settings']['expiration_time_type'] );
        $this->assertSame( 'draft', $result['expiration_settings']['expired_post_status'] );
        $this->assertNull( Normalizers::post_expiration( null ) );
    }

    public function test_form_post_newlines_match_a_browser_form_post() {
        $value = [
            'new_body'     => "Hi\n\nThere\r\nEnd\rX",
            'single'       => 'no breaks',
            'on'           => true,
            'nested'       => [ 'body' => "a\nb" ],
            'already_crlf' => "a\r\nb",
        ];

        $this->assertSame(
            [
                'new_body'     => "Hi\r\n\r\nThere\r\nEnd\r\nX",
                'single'       => 'no breaks',
                'on'           => true,
                'nested'       => [ 'body' => "a\r\nb" ],
                'already_crlf' => "a\r\nb",
            ],
            Normalizers::form_post_newlines( $value )
        );
        $this->assertNull( Normalizers::form_post_newlines( null ) );

        // Untouched text keeps the stored bytes (untouched save changes nothing).
        $stored = [ 'body' => "a\nb", 'nested' => [ 'x' => "c\nd" ] ];
        $this->assertSame( $stored, Normalizers::form_post_newlines( [ 'body' => "a\nb", 'nested' => [ 'x' => "c\nd" ] ], $stored ) );
        $this->assertSame( [ 'body' => "a\r\nb\r\nz" ], Normalizers::form_post_newlines( [ 'body' => "a\nb\nz" ], $stored ) );
    }

    public function test_a_form_saved_as_template_creates_forms_of_its_type_and_deletes_with_its_fields() {
        $form_id = $this->new_form();
        wpuf_legacy_insert_form_field( $form_id, [ 'template' => 'text_field', 'label' => 'Title', 'name' => 'title' ], null, 0 );
        update_post_meta( $form_id, 'wpuf_form_settings', [ 'submit_text' => 'Send' ] );

        $template_id = $this->store->save_as_template( $form_id, 'My layout' );

        $this->assertSame( FormStore::TEMPLATE_TYPE, get_post_type( $template_id ) );
        $this->assertSame( 'wpuf_forms', $this->store->template_form_type( $template_id ) );
        $this->assertSame( [ [ 'id' => $template_id, 'title' => 'My layout' ] ], $this->store->templates( 'wpuf_forms' ) );
        $this->assertSame( [], $this->store->templates( 'wpuf_profile' ) );

        $new_id = $this->store->create_from_saved_template( $template_id );

        $this->assertSame( 'wpuf_forms', get_post_type( $new_id ) );
        $this->assertSame( 'publish', get_post_status( $new_id ) );
        $this->assertSame( 'Send', wpuf_get_form_settings( $new_id )['submit_text'] );
        $this->assertCount( 1, wpuf_get_form_fields( $new_id ) );

        // A form id is not a template: it can not be used or deleted as one.
        $this->assertSame( 0, $this->store->create_from_saved_template( $form_id ) );
        $this->assertFalse( $this->store->delete_template( $form_id ) );
        $this->assertNotNull( get_post( $form_id ) );

        $this->assertTrue( $this->store->delete_template( $template_id ) );
        $this->assertSame( [], get_children( [ 'post_parent' => $template_id, 'post_type' => 'wpuf_input' ] ) );
        $this->assertCount( 1, wpuf_get_form_fields( $new_id ) );
    }
}
