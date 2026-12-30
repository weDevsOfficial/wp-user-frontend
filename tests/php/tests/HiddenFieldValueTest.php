<?php
/**
 * Who sets the value of a Hidden Field: the form builder, or the page as in every form made before the switch.
 *
 * @package WP_User_Frontend
 */

/**
 * @covers \WeDevs\Wpuf\Traits\FieldableTrait
 * @covers \WeDevs\Wpuf\Legacy\Frontend\FieldableTrait
 */
class HiddenFieldValueTest extends WP_UnitTestCase {

    public function tear_down() {
        unset( $_POST['campaign'] );
        parent::tear_down();
    }

    /**
     * The save code of both designs.
     *
     * @return array
     */
    public function designs() {
        return [
            'new'     => [
                new class() {
                    use \WeDevs\Wpuf\Traits\FieldableTrait;
                },
            ],
            'classic' => [
                new class() {
                    use \WeDevs\Wpuf\Legacy\Frontend\FieldableTrait;
                },
            ],
        ];
    }

    /**
     * @dataProvider designs
     *
     * @param object $design Class with the save code
     */
    public function test_a_fixed_value_is_saved_whatever_the_request_sends( $design ) {
        $saved = function ( $posted, array $field ) use ( $design ) {
            unset( $_POST['campaign'] );

            if ( null !== $posted ) {
                $_POST['campaign'] = wp_slash( $posted );
            }

            $field += [ 'template' => 'custom_hidden_field', 'input_type' => 'hidden', 'name' => 'campaign', 'meta_value' => "partner's \\ offer" ];

            return $design::prepare_meta_fields( [ $field ] )[0]['campaign'];
        };

        foreach ( [ true, 'yes', 'on', 'true', '1' ] as $fixed ) {
            foreach ( [ 'changed', '', null, [ 'a', 'b' ] ] as $posted ) {
                $this->assertSame( "partner's \\ offer", $saved( $posted, [ 'fixed_value' => $fixed ] ) );
            }
        }

        // Fields saved before the switch, and with it off: the page sets the value.
        foreach ( [ [], [ 'fixed_value' => false ], [ 'fixed_value' => '' ], [ 'fixed_value' => 'no' ] ] as $field ) {
            $this->assertSame( 'from the page', $saved( 'from the page', $field ) );
            $this->assertSame( '', $saved( '', $field ) );
        }

        // Only hidden fields know the switch.
        $this->assertSame( 'typed', $saved( 'typed', [ 'template' => 'text_field', 'input_type' => 'text', 'fixed_value' => true ] ) );
        $this->assertSame( '', $saved( 'x', [ 'fixed_value' => true, 'meta_value' => null ] ) );
    }

    public function test_only_new_fields_start_with_a_fixed_value() {
        foreach ( [ \WeDevs\Wpuf\Fields\Form_Field_Hidden::class, \WeDevs\Wpuf\Legacy\Frontend\Fields\Form_Field_Hidden::class ] as $class ) {
            $field = new $class();

            $this->assertTrue( $field->get_field_props()['fixed_value'] );
            $this->assertContains( 'fixed_value', wp_list_pluck( $field->get_options_settings(), 'name' ) );
        }

        // An old form is read as it was saved.
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_status' => 'publish' ] );
        self::factory()->post->create( [ 'post_type' => 'wpuf_input', 'post_parent' => $form, 'post_status' => 'publish', 'post_content' => maybe_serialize( [ 'template' => 'custom_hidden_field', 'input_type' => 'hidden', 'name' => 'campaign', 'meta_value' => 'x', 'is_meta' => 'yes' ] ) ] );

        $this->assertArrayNotHasKey( 'fixed_value', wpuf_get_form_fields( $form )[0] );
    }
}
