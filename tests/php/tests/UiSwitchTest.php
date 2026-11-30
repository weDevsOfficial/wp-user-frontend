<?php

use WeDevs\Wpuf\Admin\Ui_Switch;

/**
 * Classic / new admin screen resolution (ADR 0010).
 */
class UiSwitchTest extends WP_UnitTestCase {

    private function switcher() {
        return new Ui_Switch();
    }

    public function set_up() {
        parent::set_up();
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        delete_option( 'wpuf_general' );
    }

    public function test_new_ui_is_the_default_and_screens_without_classic_stay_new() {
        $switch = $this->switcher();

        $this->assertSame( Ui_Switch::NEW_UI, $switch->engine( 'wpuf-settings' ) );
        $this->assertSame( Ui_Switch::NEW_UI, $switch->engine( 'wpuf-support' ), 'no classic version' );
        $this->assertSame( '', $switch->switch_url( 'wpuf-support', Ui_Switch::CLASSIC_UI ) );
    }

    public function test_one_choice_for_the_whole_admin() {
        update_user_meta( get_current_user_id(), Ui_Switch::USER_META, Ui_Switch::CLASSIC_UI );

        $switch = $this->switcher();

        foreach ( [ 'wpuf-settings', 'wpuf_tools', 'wpuf_transaction', 'wpuf_subscription', 'wpuf-post-forms' ] as $slug ) {
            $this->assertSame( Ui_Switch::CLASSIC_UI, $switch->engine( $slug ), $slug );
        }

        $this->assertSame( Ui_Switch::NEW_UI, $switch->engine( 'wpuf-support' ), 'a screen without a classic version stays new' );
    }

    public function test_site_setting_forces_one_ui_and_hides_the_switch() {
        update_user_meta( get_current_user_id(), Ui_Switch::USER_META, Ui_Switch::CLASSIC_UI );
        update_option( 'wpuf_general', [ 'admin_ui' => 'new' ] );

        $switch = $this->switcher();

        $this->assertSame( Ui_Switch::NEW_UI, $switch->engine( 'wpuf-settings' ) );
        $this->assertSame( '', $switch->switch_url( 'wpuf-settings', Ui_Switch::CLASSIC_UI ) );

        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );
        delete_user_meta( get_current_user_id(), Ui_Switch::USER_META );
        $this->assertSame( Ui_Switch::CLASSIC_UI, $switch->engine( 'wpuf-settings' ) );
    }

    public function test_tools_transactions_and_subscribers_have_classic_screens() {
        $switch = $this->switcher();

        foreach ( [ 'wpuf_tools', 'wpuf_transaction', 'wpuf_subscribers', 'wpuf_subscription', 'wpuf-post-forms' ] as $slug ) {
            $this->assertNotNull( $switch->screen( $slug ), $slug );
        }

        $this->assertInstanceOf( \WeDevs\Wpuf\Legacy\Screens\Tools::class, $switch->classic_screen( 'wpuf_tools' ) );
    }

    public function test_classic_post_forms_covers_only_the_list_route() {
        $classic = new \WeDevs\Wpuf\Legacy\Screens\Post_Forms();

        $this->assertTrue( $classic->covers( [ 'path' => '/post-forms' ] ) );
        $this->assertFalse( $classic->covers( [ 'path' => '/post-forms/:id/edit' ] ), 'the builder stays new until its classic copy' );
    }

    public function test_switch_url_carries_a_raw_nonce() {
        $url = $this->switcher()->switch_url( 'wpuf-settings', Ui_Switch::CLASSIC_UI );

        $this->assertStringNotContainsString( '&amp;', $url );
        parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
        $this->assertSame( 'classic', $args['wpuf_ui'] );
        $this->assertSame( 'settings', $args['wpuf_ui_screen'] );
        $this->assertSame( 1, wp_verify_nonce( $args['_wpnonce'], Ui_Switch::NONCE_ACTION ) );
    }

    public function test_handle_switch_ignores_bad_nonce_and_low_capability() {
        $user = get_current_user_id();
        $_GET = [ 'page' => 'wpuf-settings', 'wpuf_ui' => 'classic', 'wpuf_ui_screen' => 'settings', '_wpnonce' => 'bad' ];

        $this->switcher()->handle_switch();
        $this->assertSame( '', get_user_meta( $user, Ui_Switch::USER_META, true ), 'bad nonce: nothing stored' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $_GET['_wpnonce'] = wp_create_nonce( Ui_Switch::NONCE_ACTION );
        $this->switcher()->handle_switch();
        $this->assertSame( '', get_user_meta( get_current_user_id(), Ui_Switch::USER_META, true ), 'subscriber: nothing stored' );

        $_GET = [];
    }
}
