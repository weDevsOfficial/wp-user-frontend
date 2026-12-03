<?php
/**
 * Values a submitter stores are shown safely: [wpuf-meta] output, attachment
 * text in the custom fields block, and WooCommerce product prices.
 *
 * @package WP_User_Frontend
 */

class StoredValueSinksTest extends WP_UnitTestCase {

    public function tear_down() {
        remove_shortcode( 'wpuf_test_canary' );
        unset( $GLOBALS['post'] );
        parent::tear_down();
    }

    private function as_current_post( $post_id ) {
        $GLOBALS['post'] = get_post( $post_id );
    }

    public function test_meta_shortcode_strips_scripts_but_keeps_plain_values_and_markup() {
        $post_id = self::factory()->post->create();
        add_post_meta( $post_id, 'colour', '<script>alert(1)</script>Blue' );
        add_post_meta( $post_id, 'colour', '<strong>Red</strong>' );
        $this->as_current_post( $post_id );

        foreach ( [ 'normal', 'repeat', 'other' ] as $type ) {
            $html = wpuf_meta_shortcode( [ 'name' => 'colour', 'type' => $type ] );

            $this->assertStringNotContainsString( '<script', $html, $type );
            $this->assertStringContainsString( 'Blue', $html, $type );
            $this->assertStringContainsString( '<strong>Red</strong>', $html, $type );
        }
    }

    public function test_meta_shortcode_file_title_is_escaped() {
        $post_id = self::factory()->post->create();
        $file_id = self::factory()->attachment->create_object( 'doc.pdf', $post_id, [ 'post_mime_type' => 'application/pdf', 'post_title' => '<img src=x onerror=alert(1)>Doc' ] );
        update_post_meta( $post_id, 'files', [ $file_id ] );
        $this->as_current_post( $post_id );

        $html = wpuf_meta_shortcode( [ 'name' => 'files', 'type' => 'file' ] );

        $this->assertStringNotContainsString( '<img', $html );
        $this->assertStringContainsString( 'Doc', $html );
    }

    public function test_meta_shortcode_map_prints_only_numbers_into_the_script() {
        $is_pro = new ReflectionProperty( wpuf(), 'is_pro' );
        $is_pro->setAccessible( true );
        $was = $is_pro->getValue( wpuf() );
        $is_pro->setValue( wpuf(), true );

        $post_id = self::factory()->post->create();
        update_post_meta( $post_id, 'where', 'alert(document.cookie)//,2' );
        update_post_meta( $post_id, 'place', '23.8103,90.4125' );
        $this->as_current_post( $post_id );

        $bad  = wpuf_meta_shortcode( [ 'name' => 'where', 'type' => 'map', 'zoom' => '1,a:alert(1)' ] );
        $good = wpuf_meta_shortcode( [ 'name' => 'place', 'type' => 'map' ] );

        $is_pro->setValue( wpuf(), $was );

        $this->assertStringNotContainsString( 'alert', $bad );
        $this->assertStringContainsString( 'LatLng(0, 2)', $bad );
        $this->assertStringContainsString( 'zoom: 1,', $bad );
        $this->assertStringContainsString( 'LatLng(23.8103, 90.4125)', $good );
    }
}
