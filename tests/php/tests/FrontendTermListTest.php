<?php
/**
 * "Most used" terms under a Text Input / Multi Select taxonomy field in the
 * React form schema (Form_Schema::most_used_terms(), #1798).
 *
 * @package WP_User_Frontend
 */

/**
 * @covers \WeDevs\Wpuf\Frontend\Forms\Form_Schema
 */
class FrontendTermListTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();
        do_action( 'rest_api_init' );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
    }

    private function category_field( array $settings ) {
        $form_id = wpuf_create_sample_form( 'Term List Form', 'wpuf_forms' );

        wpuf_insert_form_field(
            $form_id,
            array_merge(
                [
                    'input_type' => 'taxonomy',
                    'template'   => 'taxonomy',
                    'name'       => 'category',
                    'label'      => 'Category',
                    'is_meta'    => 'no',
                    'type'       => 'text',
                ],
                $settings
            ),
            null,
            99
        );

        $schema = rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/forms/' . $form_id . '/schema' ) )->get_data();

        foreach ( $schema['fields'] as $field ) {
            if ( 'category' === $field['name'] ) {
                return $field;
            }
        }

        return [];
    }

    public function test_most_used_terms_by_count_and_limit() {
        $popular = self::factory()->category->create( [ 'name' => 'Popular' ] );
        $rare    = self::factory()->category->create( [ 'name' => 'Rare' ] );

        self::factory()->post->create_many( 2, [ 'post_category' => [ $popular ] ] );
        self::factory()->post->create( [ 'post_category' => [ $rare ] ] );

        $field = $this->category_field( [ 'show_term_list' => 'yes', 'term_list_limit' => '1' ] );

        $this->assertSame( [ [ 'id' => $popular, 'name' => 'Popular' ] ], $field['most_used'] );
    }

    public function test_no_list_when_the_option_is_off_or_the_type_is_a_dropdown() {
        $this->assertArrayNotHasKey( 'most_used', $this->category_field( [] ) );
        $this->assertArrayNotHasKey( 'most_used', $this->category_field( [ 'show_term_list' => 'yes', 'type' => 'select' ] ) );
    }
}
