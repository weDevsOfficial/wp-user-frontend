<?php
/**
 * A field's "Read Only" of "no" (Pro's secondary e-mail stores yes / no) leaves
 * the field editable in the classic and server-rendered markup.
 *
 * @package WP_User_Frontend
 */

class ReadOnlyNoTest extends WP_UnitTestCase {

    public function test_only_a_set_read_only_value_marks_the_field() {
        $classes = [ 'WeDevs\Wpuf\Legacy\Frontend\Fields\Form_Field_Text', 'WeDevs\Wpuf\Fields\Form_Field_Text' ];
        $cases   = [
            'no'        => false,
            ''          => false,
            'yes'       => true,
            'array_yes' => true,
            'bool_true' => true,
        ];
        $values  = [ 'array_yes' => [ 'yes' ], 'bool_true' => true ];

        foreach ( $classes as $class ) {
            foreach ( $cases as $key => $expected ) {
                ob_start();
                ( new $class() )->print_list_attributes( [ 'name' => 'zz', 'read_only' => isset( $values[ $key ] ) ? $values[ $key ] : $key ] );
                $html = ob_get_clean();

                $this->assertSame( $expected, false !== strpos( $html, 'read-only' ), $class . ' ' . $key );
            }
        }
    }
}
