<?php
/**
 * The logged-in view of [wpuf-login] on the new UI: the login app's
 * `loggedin` view with the user's name, the account link and a plain
 * logout URL; a theme override of logged-in.php keeps the classic template.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Frontend\Renderer;

class LoggedInViewTest extends WP_UnitTestCase {

    public function test_card_boot_data() {
        $user = self::factory()->user->create_and_get( [ 'display_name' => 'Ada' ] );
        wp_set_current_user( $user->ID );

        $html = wpuf()->platform()->get( Renderer::class )->logged_in_card( $user );

        $this->assertStringContainsString( 'data-wpuf-mount="login"', $html );
        $this->assertStringContainsString( 'wpuf-user-loggedin', $html );

        preg_match( '#<script type="application/json" class="wpuf-boot">(.*?)</script>#s', $html, $match );
        $data = json_decode( $match[1], true );

        $this->assertSame( 'loggedin', $data['view'] );
        $this->assertSame( 'Ada', $data['user']['display_name'] );
        $this->assertStringNotContainsString( '&amp;', $data['logout_url'] );
    }
}
