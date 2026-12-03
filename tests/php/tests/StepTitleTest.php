<?php
/**
 * A multi-step form's step still named after the building block ("Step
 * Start", or the WCFM template's "Step End") reaches the form untitled, so
 * the progress shows "Step 1", "Step 2"; a step the admin named keeps it.
 *
 * @package WP_User_Frontend
 */

class StepTitleTest extends WP_UnitTestCase {

    public function test_default_step_names_are_not_shown_as_titles() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $form_id = wpuf_create_sample_form( 'Steps', 'wpuf_forms' );

        foreach ( [ 'Step Start', 'Step End', 'Your details' ] as $order => $label ) {
            wpuf_insert_form_field(
                $form_id,
                [
                    'input_type' => 'step_start',
                    'template'   => 'step_start',
                    'label'      => $label,
                    'name'       => 'step_start',
                    'wpuf_cond'  => null,
                ],
                null,
                10 + $order
            );
        }

        $schema = ( new \WeDevs\Wpuf\Frontend\Forms\Form_Schema() )->build( $form_id );
        $steps  = array_values( array_filter( $schema['fields'], static function ( $field ) {
            return 'step_start' === $field['template'];
        } ) );

        if ( ! $steps ) {
            $this->markTestSkipped( 'The step field type is not registered without Pro.' );
        }

        $this->assertSame( [ '', '', 'Your details' ], wp_list_pluck( $steps, 'label' ) );
    }
}
