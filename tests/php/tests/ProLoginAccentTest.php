<?php
/**
 * Pro designed login card: the button follows the site's frontend accent
 * unless the owner saved a colour (#1939). Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProLoginAccentTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( '\WeDevs\Wpuf\Pro\Admin\Login_Form_Settings' ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }
    }

    public function tear_down() {
        delete_option( 'wpuf_profile' );

        parent::tear_down();
    }

    private function style( array $saved ) {
        update_option( 'wpuf_profile', $saved );

        return ( new \WeDevs\Wpuf\Pro\Admin\Login_Form_Settings() )->get_react_style();
    }

    public function test_button_follows_the_site_accent_until_a_colour_is_saved() {
        $style = $this->style( [ 'wpuf_login_form_layout' => 'layout1' ] );

        $this->assertArrayNotHasKey( 'button_bg', $style, 'unsaved: the kit accent (--wpuf-fe-primary) applies' );
        $this->assertArrayNotHasKey( 'button_text', $style );

        $this->assertSame( '#2563EB', $this->style( [ 'wpuf_login_form_layout' => 'layout2' ] )['button_bg'], 'the black card keeps its blue button' );

        $this->assertSame( '#aa0000', $this->style( [ 'wpuf_login_form_layout' => 'layout1', 'wpuf_login_button_bg_color' => '#aa0000' ] )['button_bg'], 'a saved colour wins' );
    }
}
