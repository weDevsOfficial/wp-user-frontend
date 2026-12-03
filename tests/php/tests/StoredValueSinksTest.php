<?php
/**
 * Values a submitter stores are shown safely: [wpuf-meta] output, attachment
 * text in the custom fields block, and WooCommerce product prices.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Admin\Forms\Post\Templates\Post_Form_Template_WooCommerce;
use WeDevs\Wpuf\Frontend\Forms\Submission_Validator;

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

    public function test_attachment_text_in_custom_fields_never_runs_shortcodes() {
        add_shortcode(
            'wpuf_test_canary', function () {
                return 'CANARY_FIRED';
            }
        );
        update_option( 'wpuf_frontend_posting', [ 'cf_show_front' => 'on', 'image_caption' => 'on' ] );

        $form_id = self::factory()->post->create( [ 'post_type' => 'wpuf_forms' ] );
        wpuf_legacy_insert_form_field(
            $form_id, [
                'input_type'   => 'file_upload',
                'template'     => 'file_upload',
                'name'         => 'docs',
                'label'        => 'Docs',
                'is_meta'      => 'yes',
                'show_in_post' => 'yes',
            ]
        );

        $post_id = self::factory()->post->create();
        update_post_meta( $post_id, '_wpuf_form_id', $form_id );

        // Stored before the save side stripped shortcodes: the render must hold on its own.
        $file_id = self::factory()->attachment->create_object(
            'doc.pdf', $post_id, [
                'post_mime_type' => 'application/pdf',
                'post_title'     => 'Doc [wpuf_test_canary]',
                'post_excerpt'   => 'Caption [wpuf_test_canary]',
                'post_content'   => 'About [wpuf_test_canary]',
            ]
        );
        update_post_meta( $post_id, 'docs', [ $file_id ] );
        $this->as_current_post( $post_id );

        $html = do_shortcode( wpuf_show_custom_fields( '' ) );

        $this->assertStringNotContainsString( 'CANARY_FIRED', $html );
        $this->assertStringContainsString( 'Caption &#91;wpuf_test_canary&#93;', $html );
        $this->assertStringContainsString( 'About &#91;wpuf_test_canary&#93;', $html );
        $this->assertStringContainsString( 'Doc &#91;wpuf_test_canary&#93;', $html );
    }

    public function test_product_price_drops_negative_and_non_numeric_values() {
        $template = new Post_Form_Template_WooCommerce();
        $post_id  = self::factory()->post->create();

        update_post_meta( $post_id, '_regular_price', '-30.00' );
        update_post_meta( $post_id, '_sale_price', '' );
        $template->update_price( $post_id );
        $this->assertSame( '', get_post_meta( $post_id, '_regular_price', true ) );
        $this->assertSame( '', get_post_meta( $post_id, '_price', true ) );

        update_post_meta( $post_id, '_regular_price', '5' );
        update_post_meta( $post_id, '_sale_price', '-30' );
        $template->update_price( $post_id );
        $this->assertSame( '', get_post_meta( $post_id, '_sale_price', true ) );
        $this->assertSame( '5', get_post_meta( $post_id, '_price', true ) );

        update_post_meta( $post_id, '_regular_price', 'abc' );
        $template->update_price( $post_id );
        $this->assertSame( '', get_post_meta( $post_id, '_price', true ) );
    }

    public function test_pro_product_template_drops_a_negative_price() {
        if ( ! class_exists( '\WeDevs\Wpuf\Pro\Admin\Forms\PostTemplates\Post_Form_Template_WooCommerce' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (WPUF_TESTS_WITH_PRO=1).' );
        }

        $template = new \WeDevs\Wpuf\Pro\Admin\Forms\PostTemplates\Post_Form_Template_WooCommerce();
        $post_id  = self::factory()->post->create();

        update_post_meta( $post_id, '_regular_price', '-30.00' );
        $template->update_price( $post_id );
        $this->assertSame( '', get_post_meta( $post_id, '_price', true ) );

        update_post_meta( $post_id, '_regular_price', '50' );
        update_post_meta( $post_id, '_sale_price', '40' );
        $template->update_price( $post_id );
        $this->assertSame( '40', get_post_meta( $post_id, '_price', true ) );
    }

    public function test_product_price_keeps_valid_prices() {
        $template = new Post_Form_Template_WooCommerce();
        $post_id  = self::factory()->post->create();

        update_post_meta( $post_id, '_regular_price', '19.99' );
        update_post_meta( $post_id, '_sale_price', '14.50' );
        $template->update_price( $post_id );
        $this->assertSame( '19.99', get_post_meta( $post_id, '_regular_price', true ) );
        $this->assertSame( '14.5', get_post_meta( $post_id, '_price', true ) );

        update_post_meta( $post_id, '_regular_price', '0' );
        update_post_meta( $post_id, '_sale_price', '' );
        $template->update_price( $post_id );
        $this->assertSame( '0', get_post_meta( $post_id, '_price', true ) );
    }

    public function test_text_field_with_a_minimum_is_checked_as_a_number() {
        $validator = new Submission_Validator();
        $price     = [
            'name'            => '_regular_price',
            'template'        => 'text_field',
            'input_type'      => 'text',
            'label'           => 'Regular Price',
            'required'        => 'yes',
            'min_value_field' => '0',
            'wpuf_cond'       => [ 'condition_status' => 'no' ],
        ];
        $plain     = array_merge( $price, [ 'name' => 'note', 'label' => 'Note', 'min_value_field' => '' ] );

        $this->assertSame( 'Regular Price: the value must be at least 0.', $validator->validate( [ $price ], [ '_regular_price' => '-30.00' ] ) );
        $this->assertSame( 'Regular Price: please enter a number.', $validator->validate( [ $price ], [ '_regular_price' => 'free' ] ) );
        $this->assertSame( '', $validator->validate( [ $price ], [ '_regular_price' => '19.99' ] ) );
        $this->assertSame( '', $validator->validate( [ $plain ], [ 'note' => 'any text' ] ) );
    }

    public function test_store_prices_are_refused_when_negative_whatever_the_field_says() {
        $validator = new Submission_Validator();
        // No minimum, conditional: the price rule still applies.
        $price = [
            'name'       => 'edd_price',
            'template'   => 'numeric_text_field',
            'input_type' => 'numeric_text',
            'label'      => 'Price',
            'required'   => 'no',
            'wpuf_cond'  => [ 'condition_status' => 'yes' ],
        ];

        foreach ( [ 'edd_price', '_regular_price', '_sale_price' ] as $name ) {
            $this->assertSame( 'Please enter a price of 0 or more.', $validator->validate( [ $price ], [ $name => '-0.01' ] ), $name );
            $this->assertSame( 'Please enter a price of 0 or more.', $validator->validate( [ $price ], [ $name => 'ten' ] ), $name );
            $this->assertSame( 'Please enter a price of 0 or more.', $validator->validate( [ $price ], [ $name => [ '5' ] ] ), $name );
            $this->assertSame( '', $validator->validate( [ $price ], [ $name => '0' ] ), $name );
            $this->assertSame( '', $validator->validate( [ $price ], [ $name => '12.50' ] ), $name );
            $this->assertSame( '', $validator->validate( [ $price ], [ $name => '' ] ), $name );
        }
    }
}
