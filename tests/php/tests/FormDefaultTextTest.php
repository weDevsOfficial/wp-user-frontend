<?php
/**
 * Builder default text is not shown as content on the live form: a step
 * still named after the building block ("Step Start", the WCFM template's
 * "Step End") reaches the form untitled, so the progress shows "Step 1";
 * the old starter text of section breaks and Custom HTML shows nothing.
 * Saved forms are not rewritten.
 *
 * @package WP_User_Frontend
 */

class FormDefaultTextTest extends WP_UnitTestCase {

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

    public function test_old_starter_text_is_not_shown_on_the_form() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $form_id = wpuf_create_sample_form( 'Starter text', 'wpuf_forms' );
        $base    = [ 'is_meta' => 'no', 'wpuf_cond' => null, 'css' => '' ];

        wpuf_insert_form_field( $form_id, array_merge( $base, [ 'input_type' => 'section_break', 'template' => 'section_break', 'label' => 'About', 'name' => 'sb', 'description' => 'Some description about this section' ] ), null, 10 );
        wpuf_insert_form_field( $form_id, array_merge( $base, [ 'input_type' => 'html', 'template' => 'custom_html', 'label' => 'HTML', 'name' => 'html_1', 'html' => 'HTML Section' ] ), null, 11 );
        wpuf_insert_form_field( $form_id, array_merge( $base, [ 'input_type' => 'html', 'template' => 'custom_html', 'label' => 'HTML', 'name' => 'html_2', 'html' => '<p>Real text</p>' ] ), null, 12 );

        $fields = [];

        foreach ( ( new \WeDevs\Wpuf\Frontend\Forms\Form_Schema() )->build( $form_id )['fields'] as $field ) {
            $fields[ $field['name'] ] = $field;
        }

        $this->assertSame( '', $fields['sb']['description'] );
        $this->assertSame( '', $fields['html_1']['html'] );
        $this->assertStringContainsString( 'Real text', $fields['html_2']['html'] );
        $saved = wp_list_filter( wpuf_get_form_fields( $form_id ), [ 'name' => 'sb' ] );
        $this->assertSame( 'Some description about this section', reset( $saved )['description'], 'the saved form is not rewritten' );
    }
}

