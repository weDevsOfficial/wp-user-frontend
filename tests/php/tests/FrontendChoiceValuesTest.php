<?php
/**
 * Saved checkbox / multiselect values in the React form schema on edit: the
 * picked options as a list, split as the classic fields split the stored
 * "a | b" meta.
 *
 * @package WP_User_Frontend
 */

/**
 * @covers \WeDevs\Wpuf\Frontend\Forms\Form_Schema
 */
class FrontendChoiceValuesTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        do_action( 'rest_api_init' );
    }

    private function fields( $form_id, $post_id ) {
        $request = new WP_REST_Request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema' );
        $request->set_param( 'post_id', $post_id );
        $out = [];

        foreach ( rest_do_request( $request )->get_data()['fields'] as $field ) {
            $out[ $field['name'] ] = $field;
        }

        return $out;
    }

    public function test_multi_pick_values_come_back_as_lists() {
        $user = self::factory()->user->create( [ 'role' => 'administrator' ] );
        wp_set_current_user( $user );

        $form_id = wpuf_create_sample_form( 'Choice Form', 'wpuf_forms' );
        $options = [ 'a' => 'A', 'Café & Crème' => 'Café & Crème', 'c' => 'C' ];

        wpuf_legacy_insert_form_field( $form_id, [ 'template' => 'checkbox_field', 'input_type' => 'checkbox', 'is_meta' => 'yes', 'name' => 'picks', 'label' => 'Picks', 'options' => $options ], null, 10 );
        wpuf_legacy_insert_form_field( $form_id, [ 'template' => 'multiple_select', 'input_type' => 'multiselect', 'is_meta' => 'yes', 'name' => 'multi', 'label' => 'Multi', 'options' => $options ], null, 11 );
        wpuf_legacy_insert_form_field( $form_id, [ 'template' => 'checkbox_field', 'input_type' => 'checkbox', 'is_meta' => 'yes', 'name' => 'one', 'label' => 'One', 'options' => $options ], null, 12 );
        wpuf_legacy_insert_form_field( $form_id, [ 'template' => 'text_field', 'input_type' => 'text', 'is_meta' => 'yes', 'name' => 'plain', 'label' => 'Plain' ], null, 13 );

        $post_id = self::factory()->post->create( [ 'post_author' => $user ] );
        update_post_meta( $post_id, '_wpuf_form_id', $form_id );
        update_post_meta( $post_id, 'picks', 'a | Café & Crème' );
        update_post_meta( $post_id, 'multi', 'Café & Crème | c' );
        update_post_meta( $post_id, 'one', 'c' );
        update_post_meta( $post_id, 'plain', 'x | y' );

        $fields = $this->fields( $form_id, $post_id );

        $this->assertSame( [ 'a', 'Café & Crème' ], $fields['picks']['value'] );
        $this->assertSame( [ 'Café & Crème', 'c' ], $fields['multi']['value'] );
        $this->assertSame( [ 'c' ], $fields['one']['value'] );
        $this->assertSame( 'x | y', $fields['plain']['value'], 'other fields keep their stored string' );
    }
}
