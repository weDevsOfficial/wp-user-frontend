<?php
/**
 * The "WooCommerce attribute" options of a taxonomy field show only for a
 * taxonomy of products (not Category on a post form).
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Fields\Form_Field_Post_Taxonomy;

class TaxonomyWooAttrSettingTest extends WP_UnitTestCase {

    private function names( $tax_name ) {
        $field = new Form_Field_Post_Taxonomy( $tax_name, get_taxonomy( $tax_name ) );

        return wp_list_pluck( $field->get_options_settings(), 'name' );
    }

    public function test_woo_attribute_options_only_for_product_taxonomies() {
        $this->assertNotContains( 'woo_attr', $this->names( 'category' ) );
        $this->assertNotContains( 'woo_attr_vis', $this->names( 'category' ) );

        register_post_type( 'product' );
        register_taxonomy( 'pa_zzux_color', 'product' );

        $this->assertContains( 'woo_attr', $this->names( 'pa_zzux_color' ) );
        $this->assertContains( 'woo_attr_vis', $this->names( 'pa_zzux_color' ) );

        unregister_taxonomy( 'pa_zzux_color' );
        unregister_post_type( 'product' );
    }
}
