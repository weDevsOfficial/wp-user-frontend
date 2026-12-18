<?php
/**
 * The new UI's QR field save allow-lists the type and sanitizes every
 * parameter for its kind, as the classic copy does. The field's type inputs
 * are filled from the stored value for the post's author (a subscriber has no
 * edit_post), and stay empty for anyone else. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProQrCodeTest extends WP_UnitTestCase {

    public function tear_down() {
        unset( $_POST['qr'] );
        parent::tear_down();
    }

    private function posted( array $value ) {
        if ( ! class_exists( 'WPUF_QR_Code' ) ) {
            $file = dirname( WPUF_TESTS_PLUGIN_DIR ) . '/wpuf-pro/modules/qr-code-field/wpuf-qr-code.php';

            if ( ! class_exists( 'WP_User_Frontend_Pro' ) || ! file_exists( $file ) ) {
                $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
            }

            require_once $file;
        }

        if ( ! method_exists( 'WPUF_QR_Code', 'posted_qr_value' ) ) {
            $this->markTestSkipped( 'The classic QR module is loaded.' );
        }

        $_POST['qr'] = wp_slash( $value );
        $qr          = ( new ReflectionClass( 'WPUF_QR_Code' ) )->newInstanceWithoutConstructor();
        $method      = new ReflectionMethod( 'WPUF_QR_Code', 'posted_qr_value' );
        $method->setAccessible( true );

        return $method->invoke( $qr, 'qr' );
    }

    public function test_unknown_type_is_dropped() {
        $this->assertSame( '', $this->posted( [ 'qr_code_type' => 'javascript', 'type_param' => [] ] )['qr_code_type'] );
    }

    public function test_params_are_sanitized_by_kind() {
        $value = $this->posted(
            [
                'qr_code_type' => 'card',
                'type_param'   => [
                    'card_url'   => 'javascript:alert(1)',
                    'card_email' => 'a@example.com<script>',
                    'card_name'  => '<b>Ann</b>',
                    'nested'     => [ 'x' ],
                ],
            ]
        );

        $this->assertSame( 'card', $value['qr_code_type'] );
        $this->assertSame( '', $value['type_param']['card_url'] );
        $this->assertSame( 'a@example.comscript', $value['type_param']['card_email'] );
        $this->assertSame( 'Ann', $value['type_param']['card_name'] );
        $this->assertArrayNotHasKey( 'nested', $value['type_param'] );
    }

    public function test_valid_url_is_kept() {
        $value = $this->posted( [ 'qr_code_type' => 'url', 'type_param' => [ 'url' => 'https://example.com/a?b=1' ] ] );

        $this->assertSame( 'https://example.com/a?b=1', $value['type_param']['url'] );
    }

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
