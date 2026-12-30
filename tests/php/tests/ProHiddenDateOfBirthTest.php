<?php
/**
 * Pro's Date of Birth on a post form, both copies: a wrong date is refused, an empty one is left to
 * Submission_Validator, which knows whether a condition may have hidden the field.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Forms\Submission_Validator;

class ProHiddenDateOfBirthTest extends WP_UnitTestCase {

    public function tear_down() {
        $_POST = [];
        parent::tear_down();
    }

    public function test_a_hidden_date_of_birth_does_not_block_the_form() {
        if ( ! class_exists( 'WeDevs\Wpuf\Pro\Fields\Field_Date_Of_Birth' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        $birth = [ 'template' => 'date_of_birth_field', 'input_type' => 'date_of_birth', 'name' => 'born', 'label' => 'Born', 'required' => 'yes', 'is_meta' => 'yes', 'format' => 'dd/mm/yy', 'maxtime' => '01-01-2020', 'css' => '', 'wpuf_cond' => [ 'condition_status' => 'no' ] ];
        $yes   = [ 'condition_status' => 'yes' ];
        $step  = [ 'template' => 'step_start', 'input_type' => 'step_start', 'name' => 'step', 'label' => 'Step', 'wpuf_cond' => $yes ];
        $copies = [ \WeDevs\Wpuf\Pro\Fields\Field_Date_Of_Birth::class, \WeDevs\Wpuf\Pro\Legacy\Frontend\Fields\Field_Date_Of_Birth::class ];

        foreach ( [
            'always shown'     => [ [ $birth ], 'Born is required.' ],
            'own condition'    => [ [ [ 'wpuf_cond' => $yes ] + $birth ], '' ],
            'conditional step' => [ [ $step, $birth ], '' ],
        ] as $case => list( $fields, $message ) ) {
            $form_id = wpuf_create_sample_form( 'Birth', 'wpuf_forms' );

            foreach ( $fields as $order => $field ) {
                wpuf_legacy_insert_form_field( $form_id, $field, null, 100 + $order );
            }

            $this->assertSame( $message, ( new Submission_Validator() )->validate( $fields, [] ), $case );

            foreach ( $copies as $class ) {
                $_POST = [ 'form_id' => $form_id ];
                $this->assertSame( '', $class::validate_date_of_birth( '' ), $case . $class );

                $_POST['born'] = '31/12/2999';
                $this->assertNotSame( '', $class::validate_date_of_birth( '' ), $case . $class );

                foreach ( [ '0', [ '31/12/1990' ] ] as $made_up ) {
                    $_POST['born'] = $made_up;
                    $this->assertNotSame( '', $class::validate_date_of_birth( '' ), $case . $class . ' made up' );
                }

                $_POST['born'] = '31/12/1990';
                $this->assertSame( '', $class::validate_date_of_birth( '' ), $case . $class );
            }
        }
    }
}
