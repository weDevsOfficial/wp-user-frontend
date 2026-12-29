<?php
/**
 * A field the visitor can not see (its visibility setting) is left out of the
 * submitted fields, so a request that posts it anyway does not set it. Both
 * UIs split the fields with get_input_fields(): the new trait and the classic copies.
 *
 * @package WP_User_Frontend
 */

class FieldVisibilitySubmitTest extends WP_UnitTestCase {

    private function fields() {
        $admin_only = [
            'input_type'      => 'text',
            'template'        => 'text_field',
            'name'            => 'zz_admin_note',
            'is_meta'         => 'yes',
            'css'             => '',
            'wpuf_visibility' => [ 'selected' => 'logged_in', 'choices' => [ 'manage_options' ] ],
        ];
        $everyone = [
            'input_type'      => 'text',
            'template'        => 'text_field',
            'name'            => 'zz_city',
            'is_meta'         => 'yes',
            'css'             => '',
            'wpuf_visibility' => [ 'selected' => 'everyone', 'choices' => [] ],
        ];
        $column = [
            'input_type'   => 'column_field',
            'template'     => 'column_field',
            'inner_fields' => [ 'column-1' => [ array_merge( $admin_only, [ 'name' => 'zz_admin_col' ] ) ] ],
        ];

        // The column itself is hidden, its field has no setting of its own.
        $admin_column = [
            'input_type'      => 'column_field',
            'template'        => 'column_field',
            'css'             => '',
            'wpuf_visibility' => $admin_only['wpuf_visibility'],
            'inner_fields'    => [ 'column-1' => [ array_merge( $everyone, [ 'name' => 'zz_in_admin_col' ] ) ] ],
        ];

        return [ $admin_only, $everyone, $column, $admin_column ];
    }

    private function meta_names( $splitter ) {
        return wp_list_pluck( $splitter->get_input_fields( $this->fields() )[2], 'name' );
    }

    private function splitters() {
        $splitters = [
            new class() {
                use \WeDevs\Wpuf\Traits\FieldableTrait;
            },
        ];

        if ( trait_exists( 'WeDevs\Wpuf\Legacy\Frontend\FieldableTrait' ) ) {
            $splitters[] = new class() {
                use \WeDevs\Wpuf\Legacy\Frontend\FieldableTrait;
            };
        }

        return $splitters;
    }

    public function test_a_subscriber_can_not_set_an_admin_only_field() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

        foreach ( $this->splitters() as $splitter ) {
            $this->assertSame( [ 'zz_city' ], $this->meta_names( $splitter ) );
        }

        // An administrator still sets it.
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        foreach ( $this->splitters() as $splitter ) {
            $names = $this->meta_names( $splitter );
            sort( $names );
            $this->assertSame( [ 'zz_admin_col', 'zz_admin_note', 'zz_city', 'zz_in_admin_col' ], $names );
        }
    }
}
