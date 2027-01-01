<?php
/**
 * The builder's Preview of a registration form shows the form to the admin
 * (submit locked); everyone else who is logged in still gets the
 * "already logged in" message.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Forms\Form_Schema;

class RegistrationPreviewTest extends WP_UnitTestCase {

    private $form_id;

    public function set_up() {
        parent::set_up();
        $this->form_id = self::factory()->post->create( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish' ] );
        self::factory()->post->create(
            [
                'post_type'    => 'wpuf_input',
                'post_status'  => 'publish',
                'post_parent'  => $this->form_id,
                'post_content' => maybe_serialize( [ 'template' => 'text_field', 'input_type' => 'text', 'is_meta' => 'yes', 'name' => 'city', 'label' => 'City' ] ),
            ]
        );
        update_option( 'users_can_register', 1 );
    }

    public function tear_down() {
        unset( $_GET['wpuf_preview'], $_GET['form_id'] );
        parent::tear_down();
    }

    private function state() {
        $schema = wpuf()->platform()->get( Form_Schema::class )->build( $this->form_id, 0, [ 'mode' => 'registration' ] );

        return $schema['state'];
    }

    public function test_admin_preview_opens_the_form_with_the_submit_locked() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertSame( 'logged_in', $this->state()['reason'] );

        $_GET['wpuf_preview'] = '1';
        $_GET['form_id']      = (string) $this->form_id;
        $state                = $this->state();
        $this->assertTrue( $state['open'], wp_json_encode( $state ) );
        $this->assertTrue( $state['locked'] );

        // Another form's preview does not open this one.
        $_GET['form_id'] = (string) ( $this->form_id + 1000 );
        $this->assertSame( 'logged_in', $this->state()['reason'] );
    }

    public function test_preview_flag_does_nothing_for_other_users() {
        $_GET['wpuf_preview'] = '1';
        $_GET['form_id']      = (string) $this->form_id;

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertSame( 'logged_in', $this->state()['reason'] );
    }
}
