<?php
/**
 * `[wpuf_edit]` returns its markup and leaves no output buffer open: the
 * guest login form and the early messages were printed / left in two open
 * buffers, which on block themes put the login form before <!DOCTYPE html>.
 *
 * @package WP_User_Frontend
 */

class EditShortcodeOutputTest extends WP_UnitTestCase {

    private function render() {
        $level = ob_get_level();

        ob_start();
        $html    = do_shortcode( '[wpuf_edit]' );
        $printed = ob_get_clean();

        return [ $html, $printed, ob_get_level() - $level ];
    }

    public function test_guest_gets_the_login_gate_returned_not_printed() {
        wp_set_current_user( 0 );

        [ $html, $printed, $open ] = $this->render();

        // The login gate card the account and dashboard show.
        $this->assertStringContainsString( 'wpuf-state-card--login', $html );
        $this->assertStringContainsString( 'wp-login.php', $html );
        $this->assertSame( '', $printed );
        $this->assertSame( 0, $open, 'no buffer left open' );
    }

    public function test_early_messages_leave_no_buffer_open() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );

        [ $html, $printed, $open ] = $this->render();

        $this->assertStringContainsString( 'Please re-open the post', $html );
        $this->assertSame( '', $printed );
        $this->assertSame( 0, $open );
    }

    public function test_dead_end_notices_link_to_the_account_page() {
        $account = self::factory()->post->create( [ 'post_type' => 'page', 'post_status' => 'publish' ] );
        $options = (array) get_option( 'wpuf_my_account', [] );
        update_option( 'wpuf_my_account', array_merge( $options, [ 'account_page' => $account ] ) );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );

        [ $html ] = $this->render();

        $this->assertStringContainsString( 'href="' . esc_url( get_permalink( $account ) ) . '"', $html, 'the empty edit page links back' );
        $this->assertStringContainsString( get_permalink( $account ), \WeDevs\Wpuf\Frontend\Forms\Form_Schema::account_link( 'Go' ) );

        update_option( 'wpuf_my_account', $options );
        $this->assertSame( '', \WeDevs\Wpuf\Frontend\Forms\Form_Schema::account_link( 'Go' ), 'no account page, no link' );
    }
}

