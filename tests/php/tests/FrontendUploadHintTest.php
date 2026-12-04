<?php
/**
 * Pro's file upload hint lists the allowed types with a space after each
 * comma, so on a phone it wraps between types instead of inside a word.
 *
 * @package WP_User_Frontend
 */

class FrontendUploadHintTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( 'WP_User_Frontend_Pro' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

    }

    public function test_every_type_is_followed_by_a_space() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $form_id = wpuf_create_sample_form( 'Upload hint', 'wpuf_forms' );

        wpuf_legacy_insert_form_field( $form_id, [ 'template' => 'file_upload', 'input_type' => 'file_upload', 'name' => 'docs', 'label' => 'Docs', 'is_meta' => 'yes', 'required' => 'no', 'max_size' => '1024', 'count' => '1', 'extension' => [ 'images', 'pdf' ] ], null, 10 );

        $fields = wp_list_filter( ( new \WeDevs\Wpuf\Frontend\Forms\Form_Schema() )->build( $form_id )['fields'], [ 'name' => 'docs' ] );
        $hint   = reset( $fields )['instructions'];

        $this->assertStringContainsString( 'JPG, JPEG', $hint );
        $this->assertDoesNotMatchRegularExpression( '/,\S/', $hint );
    }
}
