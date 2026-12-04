<?php
/**
 * A logout link copied into a menu (Tools > Add Logout to Menu) keeps
 * working: each logged-in member gets a link with their own nonce, in classic
 * menus and in block navigation, and visitors do not get it.
 *
 * @package WP_User_Frontend
 */

class LogoutMenuLinkTest extends WP_UnitTestCase {

    public function test_a_stored_logout_link_is_made_fresh_for_each_member() {
        $admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
        $member = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        wp_set_current_user( $admin );
        $stored = html_entity_decode( wpuf_get_logout_url(), ENT_QUOTES, 'UTF-8' );

        wp_set_current_user( $member );
        $fresh = wpuf_get_logout_url();
        $this->assertNotSame( $stored, $fresh, 'the copied link carries the admin\'s nonce' );

        $item  = (object) [ 'url' => $stored, 'classes' => [] ];
        $items = wpuf_filter_logout_menu_items( [ $item ] );
        $this->assertSame( $fresh, $items[0]->url, 'classic menu' );

        $html = wpuf_refresh_logout_navigation_link( '<a href="' . esc_url( $stored ) . '">Log out</a>', [ 'attrs' => [ 'url' => $stored ] ] );
        $this->assertStringContainsString( esc_url( $fresh ), $html, 'block navigation' );

        wp_set_current_user( 0 );
        $this->assertSame( [], wpuf_filter_logout_menu_items( [ $item ] ), 'visitors do not get the link' );
    }
}
