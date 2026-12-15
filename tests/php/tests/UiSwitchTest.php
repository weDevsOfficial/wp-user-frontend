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
        // A site on the new UI (what a fresh install stores); the default tests clear it.
        update_option( 'wpuf_general', [ 'admin_ui' => 'new' ] );
    }

    public function test_updated_site_without_a_choice_gets_the_new_ui() {
        // A site updating from 4.x stores no choice: it moves to the new UI (owner 2026-12-03).
        delete_option( 'wpuf_general' );

        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui() );
        $this->assertFalse( Ui_Switch::is_classic_site() );

        // An old empty setting means new too.
        update_option( 'wpuf_general', [ 'admin_ui' => '' ] );
        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui() );

        // An admin who switched back keeps the classic UI.
        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );
        $this->assertTrue( Ui_Switch::is_classic_site() );
    }

    public function test_fresh_install_and_update_start_on_the_new_ui() {
        delete_option( 'wpuf_installed' );
        delete_option( 'wpuf_general' );
        ( new \WeDevs\Wpuf\Installer() )->install();

        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui(), 'first activation' );

        // An existing site (installed before) re-activated or updated with no choice: the new UI.
        update_option( 'wpuf_general', [ 'show_admin_bar' => [ 'administrator' ] ] );
        ( new \WeDevs\Wpuf\Installer() )->install();

        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui(), 'existing install' );

        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );
        ( new \WeDevs\Wpuf\Installer() )->install();

        $this->assertSame( Ui_Switch::CLASSIC_UI, Ui_Switch::site_ui(), 'a classic choice stays' );

        update_option( 'wpuf_general', [ 'admin_ui' => 'new' ] );
        ( new \WeDevs\Wpuf\Installer() )->install();

        $this->assertSame( Ui_Switch::NEW_UI, Ui_Switch::site_ui(), 'a saved choice stays' );
    }

    public function test_one_site_choice_for_every_screen_and_every_user() {
        $switch = $this->switcher();
        $slugs  = [ 'wpuf-settings', 'wpuf_tools', 'wpuf_transaction', 'wpuf_subscribers', 'wpuf_subscription', 'wpuf-post-forms' ];

        // On the new UI every screen stays new; the screens with a classic version have one.
        $this->assertSame( Ui_Switch::NEW_UI, $switch->engine( 'wpuf-settings' ) );
        $this->assertSame( '', $switch->switch_url( 'wpuf-support', Ui_Switch::CLASSIC_UI ), 'no classic version' );

        foreach ( $slugs as $slug ) {
            $this->assertNotNull( $switch->screen( $slug ), $slug );
        }

        $this->assertInstanceOf( \WeDevs\Wpuf\Legacy\Screens\Tools::class, $switch->classic_screen( 'wpuf_tools' ) );

        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );

        $switch = $this->switcher();

        foreach ( $slugs as $slug ) {
            $this->assertSame( Ui_Switch::CLASSIC_UI, $switch->engine( $slug ), $slug );
        }

        $this->assertSame( Ui_Switch::NEW_UI, $switch->engine( 'wpuf-support' ), 'a screen without a classic version stays new' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertTrue( Ui_Switch::is_classic_site(), 'the frontend follows the same choice for every visitor' );
        $this->assertNotSame( '', $switch->switch_url( 'wpuf-settings', Ui_Switch::NEW_UI ) );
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

    public function test_site_switch_lands_back_on_the_app_screen_it_was_made_from() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $landed = [];
        $catch  = function ( $location ) use ( &$landed ) {
            $landed[] = $location;
            throw new \RuntimeException( 'redirected' );
        };
        add_filter( 'wp_redirect', $catch );

        foreach ( [ 'admin.php?page=wpuf-settings', 'https://evil.example/wp-admin/admin.php' ] as $back ) {
            $_GET = [
                'wpuf_ui'        => 'classic',
                'wpuf_ui_screen' => 'site',
                '_wpnonce'       => wp_create_nonce( 'wpuf_switch_ui' ),
                'wpuf_ui_back'   => $back,
            ];

            try {
                $this->switcher()->handle_switch();
            } catch ( \RuntimeException $e ) {
                unset( $e );
            }
        }

        remove_filter( 'wp_redirect', $catch );
        $_GET = [];

        $this->assertSame( [ admin_url( 'admin.php?page=wpuf-settings' ), admin_url( 'admin.php?page=wp-user-frontend' ) ], $landed );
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

    public function test_classic_forms_list_without_orderby_is_newest_date_first() {
        global $wp_rest_server;
        $wp_rest_server = new WP_REST_Server();
        do_action( 'rest_api_init', $wp_rest_server );

        // Higher id, older date: id order and date order disagree.
        $newer = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_date' => '2026-01-02 00:00:00' ] );
        $older = self::factory()->post->create( [ 'post_type' => 'wpuf_forms', 'post_date' => '2026-01-01 00:00:00' ] );

        $ids = function ( $query ) use ( $wp_rest_server, $newer, $older ) {
            $request = new WP_REST_Request( 'GET', '/wpuf/v1/wpuf_form' );
            $request->set_query_params( $query );
            $data = $wp_rest_server->dispatch( $request )->get_data();

            return array_values( array_intersect( wp_list_pluck( $data['result'], 'ID' ), [ $newer, $older ] ) );
        };

        $this->assertSame( [ $older, $newer ], $ids( [] ), 'new UI keeps the id default' );

        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );
        $this->assertSame( [ $newer, $older ], $ids( [] ), 'classic list: newest date first, as develop' );
        $this->assertSame( [ $older, $newer ], $ids( [ 'orderby' => 'id' ] ), 'an explicit orderby still wins' );

        $wp_rest_server = null;
    }

    public function test_classic_admin_ajax_actions_only_on_a_classic_site() {
        $actions = [ 'wpuf_form_builder_save_form', 'wpuf_form_setting_post', 'wpuf_form_roles', 'wpuf_import_forms' ];
        $clear   = function () use ( $actions ) {
            foreach ( $actions as $action ) {
                remove_all_actions( 'wp_ajax_' . $action );
            }
        };

        add_filter( 'wp_doing_ajax', '__return_true' );

        $clear();
        \WeDevs\Wpuf\Legacy\Bootstrap::admin_init();
        foreach ( $actions as $action ) {
            $this->assertFalse( has_action( 'wp_ajax_' . $action ), 'new UI: ' . $action );
        }

        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );
        \WeDevs\Wpuf\Legacy\Bootstrap::admin_init();
        foreach ( $actions as $action ) {
            $this->assertNotFalse( has_action( 'wp_ajax_' . $action ), 'classic UI: ' . $action );
        }

        $clear();
        remove_filter( 'wp_doing_ajax', '__return_true' );
    }

    public function test_classic_save_runs_before_another_plugins_handler_and_skips_its_forms() {
        add_filter( 'wp_doing_ajax', '__return_true' );
        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );
        remove_all_actions( 'wp_ajax_wpuf_form_builder_save_form' );

        // weForms registers the same action at priority 10 before WPUF loads.
        $other = function () {};
        add_action( 'wp_ajax_wpuf_form_builder_save_form', $other );

        \WeDevs\Wpuf\Legacy\Bootstrap::admin_init();

        $callbacks = $GLOBALS['wp_filter']['wp_ajax_wpuf_form_builder_save_form']->callbacks;
        $this->assertArrayHasKey( 5, $callbacks, 'WPUF save registered ahead of the other handler' );
        $this->assertSame( 10, has_action( 'wp_ajax_wpuf_form_builder_save_form', $other ) );

        // A weForms contact form is left alone: no JSON response, nothing saved.
        register_post_type( 'wpuf_contact_form' );
        $contact = self::factory()->post->create( [ 'post_type' => 'wpuf_contact_form' ] );
        $_POST   = [ 'form_data' => http_build_query( [ 'wpuf_form_id' => $contact ] ) ];

        $this->assertNull( ( new \WeDevs\Wpuf\Legacy\Admin\Form_Builder_Ajax() )->save_form() );

        $_POST = [];
        unregister_post_type( 'wpuf_contact_form' );
        remove_all_actions( 'wp_ajax_wpuf_form_builder_save_form' );
        remove_filter( 'wp_doing_ajax', '__return_true' );
    }

    public function test_pro_follows_the_site_choice() {
        if ( ! class_exists( \WeDevs\Wpuf\Pro\Legacy\Bootstrap::class ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        $this->assertFalse( \WeDevs\Wpuf\Pro\Legacy\Bootstrap::classic() );

        update_option( 'wpuf_general', [ 'admin_ui' => 'classic' ] );
        $this->assertTrue( \WeDevs\Wpuf\Pro\Legacy\Bootstrap::classic() );

        $screens = apply_filters( 'wpuf_admin_ui_screens', [] );
        $this->assertSame( \WeDevs\Wpuf\Pro\Legacy\Screens\Profile_Forms::class, $screens['wpuf-profile-forms']['classic'] );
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
