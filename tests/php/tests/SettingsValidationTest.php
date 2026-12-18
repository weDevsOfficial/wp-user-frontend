<?php
/**
 * The React settings save refuses a changed value that is not one of its
 * choices or a number out of its range, names the field, and leaves values
 * stored before (even out of range) alone.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\REST\Controllers\SettingsController;

/**
 * Settings save validation.
 */
class SettingsValidationTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        delete_option( 'wpuf_payment' );
        delete_option( 'wpuf_general' );
        delete_option( 'wpuf_frontend_posting' );
    }

    private function save( $settings ) {
        $request = new WP_REST_Request( 'POST', '/wpuf/v1/settings' );
        $request->set_param( 'settings', $settings );

        return ( new SettingsController() )->save_items( $request );
    }

    private function assert_refused( $response, $field, $label ) {
        $data = $response->get_data();

        $this->assertSame( 400, $response->get_status() );
        $this->assertFalse( $data['success'] );
        $this->assertContains( $field, wp_list_pluck( $data['errors'], 'field' ) );
        $this->assertStringContainsString( $label, $data['message'], 'the message names the field' );
    }

    public function test_number_outside_its_range_is_refused_not_clamped() {
        update_option( 'wpuf_payment', [ 'failed_retry' => '2' ] );

        $this->assert_refused( $this->save( [ 'wpuf_payment' => [ 'failed_retry' => '9' ] ] ), 'failed_retry', 'Retry Failed Payment' );
        $this->assert_refused( $this->save( [ 'wpuf_payment' => [ 'failed_retry' => '0' ] ] ), 'failed_retry', 'Retry Failed Payment' );
        $this->assert_refused( $this->save( [ 'wpuf_payment' => [ 'failed_retry' => '' ] ] ), 'failed_retry', 'Retry Failed Payment' );
        $this->assert_refused( $this->save( [ 'wpuf_payment' => [ 'wpuf_price_num_decimals' => '-1' ] ] ), 'wpuf_price_num_decimals', 'Number of Decimals' );
        $this->assert_refused( $this->save( [ 'wpuf_payment' => [ 'wpuf_price_num_decimals' => '1.5' ] ] ), 'wpuf_price_num_decimals', 'Number of Decimals' );
        $this->assert_refused( $this->save( [ 'wpuf_payment' => [ 'wpuf_price_num_decimals' => 'abc' ] ] ), 'wpuf_price_num_decimals', 'Number of Decimals' );
        $this->assertSame( '2', get_option( 'wpuf_payment' )['failed_retry'], 'a refused save writes nothing' );

        $this->assertSame( 200, $this->save( [ 'wpuf_payment' => [ 'failed_retry' => '4', 'wpuf_price_num_decimals' => '0' ] ] )->get_status() );
        $this->assertSame( '4', get_option( 'wpuf_payment' )['failed_retry'] );
    }

    public function test_page_picker_takes_only_a_published_page_or_nothing() {
        $published = self::factory()->post->create( [ 'post_type' => 'page', 'post_status' => 'publish' ] );
        $draft     = self::factory()->post->create( [ 'post_type' => 'page', 'post_status' => 'draft' ] );
        $post      = self::factory()->post->create( [ 'post_type' => 'post', 'post_status' => 'publish' ] );

        $this->assert_refused( $this->save( [ 'wpuf_frontend_posting' => [ 'edit_page_id' => (string) $draft ] ] ), 'edit_page_id', 'Edit Page' );
        $this->assert_refused( $this->save( [ 'wpuf_frontend_posting' => [ 'edit_page_id' => (string) $post ] ] ), 'edit_page_id', 'Edit Page' );
        $this->assert_refused( $this->save( [ 'wpuf_frontend_posting' => [ 'edit_page_id' => '999999' ] ] ), 'edit_page_id', 'Edit Page' );

        $this->assertSame( 200, $this->save( [ 'wpuf_frontend_posting' => [ 'edit_page_id' => (string) $published ] ] )->get_status() );
        $this->assertSame( 200, $this->save( [ 'wpuf_frontend_posting' => [ 'edit_page_id' => '' ] ] )->get_status() );
    }

    public function test_select_radio_and_list_values_must_be_listed() {
        $this->assert_refused( $this->save( [ 'wpuf_general' => [ 'admin_access' => 'do_anything' ] ] ), 'admin_access', 'Admin area access' );
        $this->assert_refused( $this->save( [ 'wpuf_general' => [ 'show_admin_bar' => [ 'administrator', 'no_such_role' ] ] ] ), 'show_admin_bar', 'Show Admin Bar' );
        $this->assert_refused( $this->save( [ 'wpuf_payment' => [ 'paypal_test_mode' => 'maybe' ] ] ), 'paypal_test_mode', 'PayPal' );

        $this->assertSame( 200, $this->save( [ 'wpuf_general' => [ 'admin_access' => 'manage_options', 'show_admin_bar' => [ 'administrator' ] ] ] )->get_status() );
        // The AI model list is fetched live from the provider: any model the screen offers is kept.
        $this->assertSame( 200, $this->save( [ 'wpuf_ai' => [ 'ai_model' => 'model-listed-by-the-provider' ] ] )->get_status() );
    }

    public function test_values_stored_out_of_range_before_still_load_and_the_rest_saves() {
        update_option( 'wpuf_payment', [ 'failed_retry' => '9', 'wpuf_price_num_decimals' => '2' ] );

        // The screen sends an unchanged value back (or not at all): not checked.
        $response = $this->save( [ 'wpuf_payment' => [ 'failed_retry' => '9', 'wpuf_price_num_decimals' => '3' ] ] );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( '9', get_option( 'wpuf_payment' )['failed_retry'], 'kept as stored, not clamped' );
        $this->assertSame( '3', get_option( 'wpuf_payment' )['wpuf_price_num_decimals'] );

        $loaded = ( new SettingsController() )->get_items( new WP_REST_Request( 'GET', '/wpuf/v1/settings' ) )->get_data();
        $this->assertSame( '9', $loaded['data']['values']['wpuf_payment']['failed_retry'] );

        // Once the admin changes it, the new value must be in range.
        $this->assert_refused( $this->save( [ 'wpuf_payment' => [ 'failed_retry' => '8' ] ] ), 'failed_retry', 'Retry Failed Payment' );
    }
}
