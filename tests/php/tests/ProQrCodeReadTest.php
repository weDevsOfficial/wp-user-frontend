<?php
/**
 * The QR field's type inputs are filled from the stored value for the post's
 * author (a subscriber has no edit_post), and stay empty for anyone else.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProQrCodeReadTest extends WP_UnitTestCase {

    private function inputs( $post_id ) {
        if ( ! class_exists( 'WPUF_Ajax_QR_Code' ) ) {
            $file = dirname( WPUF_TESTS_PLUGIN_DIR ) . '/wpuf-pro/modules/qr-code-field/classes/ajax.php';

            if ( ! class_exists( 'WP_User_Frontend_Pro' ) || ! file_exists( $file ) ) {
                $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
            }

            require_once $file;
        }

        if ( ! method_exists( 'WPUF_Ajax_QR_Code', 'type_param_form' ) ) {
            $this->markTestSkipped( 'The classic QR module is loaded.' );
        }

        $qr = ( new ReflectionClass( 'WPUF_Ajax_QR_Code' ) )->newInstanceWithoutConstructor();

        return $qr->type_param_form( 'text', $post_id, 'qr', 'post' );
    }

    public function test_author_without_edit_post_reads_own_value_others_do_not() {
        $author = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $other  = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $post   = self::factory()->post->create( [ 'post_author' => $author ] );

        update_post_meta( $post, 'qr', [ 'qr_code_type' => 'text', 'type_param' => [ 'text' => 'zz-kept' ] ] );

        wp_set_current_user( $author );
        $this->assertStringContainsString( 'value="zz-kept"', $this->inputs( $post ) );

        wp_set_current_user( $other );
        $this->assertStringNotContainsString( 'zz-kept', $this->inputs( $post ) );

        wp_set_current_user( 0 );
        $this->assertStringNotContainsString( 'zz-kept', $this->inputs( $post ) );
    }
}
