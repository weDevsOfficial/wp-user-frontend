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

    public function test_one_site_choice_for_every_screen_and_every_user() {
        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );

        $switch = $this->switcher();

        foreach ( [ 'wpuf-settings', 'wpuf_tools', 'wpuf_transaction', 'wpuf_subscription', 'wpuf-post-forms' ] as $slug ) {
            $this->assertSame( Ui_Switch::CLASSIC_UI, $switch->engine( $slug ), $slug );
        }

        $this->assertSame( Ui_Switch::NEW_UI, $switch->engine( 'wpuf-support' ), 'a screen without a classic version stays new' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertTrue( Ui_Switch::is_classic_site(), 'the frontend follows the same choice for every visitor' );
        $this->assertNotSame( '', $switch->switch_url( 'wpuf-settings', Ui_Switch::NEW_UI ) );
    }

    public function test_old_empty_setting_means_new() {
        update_option( 'wpuf_general', [ 'admin_ui' => '' ] );

        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui() );
    }

    public function test_tools_transactions_and_subscribers_have_classic_screens() {
        $switch = $this->switcher();

        foreach ( [ 'wpuf_tools', 'wpuf_transaction', 'wpuf_subscribers', 'wpuf_subscription', 'wpuf-post-forms' ] as $slug ) {
            $this->assertNotNull( $switch->screen( $slug ), $slug );
        }

        $this->assertInstanceOf( \WeDevs\Wpuf\Legacy\Screens\Tools::class, $switch->classic_screen( 'wpuf_tools' ) );
    }

    public function test_classic_post_forms_covers_the_list_and_the_builder() {
        $classic = new \WeDevs\Wpuf\Legacy\Screens\Post_Forms();

        $this->assertTrue( $classic->covers( [ 'path' => '/post-forms' ] ) );
        $this->assertTrue( $classic->covers( [ 'path' => '/post-forms/:id/edit' ] ) );
    }

    public function test_switch_url_carries_a_raw_nonce() {
        $url = $this->switcher()->switch_url( 'wpuf-settings', Ui_Switch::CLASSIC_UI );

        $this->assertStringNotContainsString( '&amp;', $url );
        parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
        $this->assertSame( 'classic', $args['wpuf_ui'] );
        $this->assertSame( 'settings', $args['wpuf_ui_screen'] );
        $this->assertSame( 1, wp_verify_nonce( $args['_wpnonce'], Ui_Switch::NONCE_ACTION ) );
    }

    public function test_site_switch_url_works_from_any_screen_and_keeps_the_way_back() {
        $url = $this->switcher()->site_switch_url( Ui_Switch::CLASSIC_UI, admin_url( 'admin.php?page=wpuf_reports' ) );

        parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
        $this->assertSame( 'classic', $args['wpuf_ui'] );
        $this->assertSame( 'site', $args['wpuf_ui_screen'] );
        $this->assertSame( admin_url( 'admin.php?page=wpuf_reports' ), $args['wpuf_ui_back'] );
        $this->assertSame( 1, wp_verify_nonce( $args['_wpnonce'], Ui_Switch::NONCE_ACTION ) );
    }

    public function test_site_switch_refuses_bad_nonce_and_low_capability() {
        $_GET = [ 'wpuf_ui' => 'classic', 'wpuf_ui_screen' => 'site', '_wpnonce' => 'bad' ];
        $this->switcher()->handle_switch();
        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui(), 'bad nonce: nothing stored' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $_GET['_wpnonce'] = wp_create_nonce( Ui_Switch::NONCE_ACTION );
        $this->switcher()->handle_switch();
        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui(), 'subscriber: nothing stored' );

        $_GET = [];
    }

    public function test_handle_switch_ignores_bad_nonce_and_low_capability() {
        $_GET = [ 'page' => 'wpuf-settings', 'wpuf_ui' => 'classic', 'wpuf_ui_screen' => 'settings', '_wpnonce' => 'bad' ];

        $this->switcher()->handle_switch();
        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui(), 'bad nonce: nothing stored' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $_GET['_wpnonce'] = wp_create_nonce( Ui_Switch::NONCE_ACTION );
        $this->switcher()->handle_switch();
        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui(), 'subscriber: nothing stored' );

        $_GET = [];
    }
}
