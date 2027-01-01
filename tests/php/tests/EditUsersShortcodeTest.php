<?php
/**
 * `[wpuf-edit-users]` works with Pro active too: its functions were loaded
 * only by the free loader, so the raw tag printed. Run it with and without
 * WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class EditUsersShortcodeTest extends WP_UnitTestCase {

    public function tear_down() {
        unset( $_GET['action'], $_GET['user_id'] );
        parent::tear_down();
    }

    public function test_the_shortcode_renders_the_user_list_and_edit_form() {
        $this->assertTrue( is_callable( 'wpuf_edit_users' ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertStringContainsString( 'You don&#039;t have permission', do_shortcode( '[wpuf-edit-users]' ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $list = do_shortcode( '[wpuf-edit-users]' );
        $this->assertStringNotContainsString( '[wpuf-edit-users]', $list );
        $this->assertStringContainsString( 'action=edit', $list );

        $other           = self::factory()->user->create( [ 'role' => 'author', 'first_name' => 'Zzfirst' ] );
        $_GET['action']  = 'edit';
        $_GET['user_id'] = (string) $other;
        $form            = do_shortcode( '[wpuf-edit-users]' );
        $this->assertStringContainsString( 'id="your-profile"', $form );
        $this->assertStringContainsString( 'value="Zzfirst"', $form );
    }
}
