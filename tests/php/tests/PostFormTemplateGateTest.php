<?php
/**
 * A post form made from a plugin's template (WooCommerce, EDD) still submits
 * while that plugin is off: the template's after-save work is skipped
 * instead of calling the plugin's missing functions.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Admin\Forms\Post\Templates\Post_Form_Template_WooCommerce;
use WeDevs\Wpuf\Admin\Forms\Post\Templates\Post_Form_Templates;

class PostFormTemplateGateTest extends WP_UnitTestCase {

    public function test_a_template_whose_plugin_is_off_is_skipped_after_save() {
        if ( class_exists( 'WooCommerce' ) ) {
            $this->markTestSkipped( 'WooCommerce is loaded.' );
        }

        $register = function ( $templates ) {
            $templates['post_form_template_woocommerce'] = new Post_Form_Template_WooCommerce();

            return $templates;
        };

        add_filter( 'wpuf_get_post_form_templates', $register );

        $post_id = self::factory()->post->create();
        $form_id = self::factory()->post->create( [ 'post_type' => 'wpuf_forms' ] );

        // Only the templates listener on the hook (the test case restores the hooks after).
        remove_all_actions( 'wpuf_add_post_after_insert' );
        add_action( 'wpuf_add_post_after_insert', [ new Post_Form_Templates(), 'post_form_submission' ], 10, 3 );
        do_action( 'wpuf_add_post_after_insert', $post_id, $form_id, [ 'form_template' => 'post_form_template_woocommerce' ] );

        remove_filter( 'wpuf_get_post_form_templates', $register );

        $this->assertFalse( function_exists( 'wc_get_product' ) );
        $this->assertSame( '', get_post_meta( $post_id, '_product_image_gallery', true ) );
    }
}
