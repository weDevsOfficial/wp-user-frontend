<?php
/**
 * Who sees a menu item (Pro ADR 0035).
 *
 * @package WP_User_Frontend
 */

/**
 * Menu restriction tests.
 */
class ProMenuRestrictionTest extends WP_UnitTestCase {

    /**
     * A child of a hidden item is hidden, whatever its own rule says (wpuf-pro#2114).
     */
    public function test_children_of_a_hidden_item_are_hidden() {
        if ( ! class_exists( '\WeDevs\Wpuf\Pro\Menu_Restriction' ) ) {
            $this->markTestSkipped( 'Needs WP User Frontend Pro.' );
        }

        $item  = function ( $id, $parent, $who, $object = 'custom' ) {
            return (object) [ 'ID' => $id, 'menu_item_parent' => (string) $parent, 'object' => $object, 'wpuf_which_users' => $who, 'wpuf_roles' => [] ];
        };
        $shown = function ( $user, $parent_rule ) use ( $item ) {
            wp_set_current_user( $user );
            $items = [ $item( 1, 0, $parent_rule ), $item( 2, 1, '' ), $item( 3, 1, 'logged_in' ), $item( 4, 1, 'logged_out' ), $item( 5, 1, 'sub_packs' ), $item( 6, 1, '', 'wpuf_login' ), $item( 7, 1, '', 'wpuf_logout' ), $item( 8, 4, 'logged_out' ), $item( 9, 0, 'logged_out' ) ];

            return wp_list_pluck( array_values( \WeDevs\Wpuf\Pro\Menu_Restriction::exclude_menu_items( $items ) ), 'ID' );
        };
        $user  = self::factory()->user->create();

        $this->assertSame( [ 9 ], $shown( 0, 'logged_in' ), 'visitor, hidden parent' );
        $this->assertSame( [], $shown( $user, 'logged_out' ), 'member, hidden parent' );
        // Under a visible parent every item follows its own rule.
        $this->assertSame( [ 1, 2, 4, 5, 6, 8, 9 ], $shown( 0, '' ) );
        $this->assertSame( [ 1, 2, 3, 5, 7 ], $shown( $user, '' ) );
    }
}
