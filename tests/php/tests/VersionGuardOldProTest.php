<?php
/**
 * An older Pro (before 5.0.0: main class loaded, no WPUF_PRO_PLATFORM_VERSION)
 * is not started: its plugins_loaded boot is removed and free runs as the
 * free plugin. Runs in its own process: it declares a stand-in Pro class.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Platform\VersionGuard;

class VersionGuardOldProTest extends WP_UnitTestCase {

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_older_pro_is_stopped_and_free_runs_alone() {
        if ( class_exists( 'WP_User_Frontend_Pro', false ) ) {
            $this->markTestSkipped( 'The real Pro is loaded.' );
        }

        // What an older Pro's main file does when it loads: the singleton hooks its boot.
        eval( // phpcs:ignore Squiz.PHP.Eval.Discouraged -- a stand-in for the older Pro's main file.
            'class WP_User_Frontend_Pro {
                public static $instance;
                public static function instance() { return self::$instance ?: ( self::$instance = new self() ); }
                public function __construct() { add_action( "plugins_loaded", [ $this, "init_plugin" ] ); }
                public function init_plugin() {}
            }
            function wpuf_pro() { return WP_User_Frontend_Pro::instance(); }'
        );
        wpuf_pro();

        $this->assertTrue( VersionGuard::pro_needs_update() );
        $this->assertFalse( wpuf_is_pro_active(), 'free runs as the free plugin' );
        $this->assertSame( 10, has_action( 'plugins_loaded', [ wpuf_pro(), 'init_plugin' ] ) );

        $this->assertTrue( VersionGuard::stop_outdated_pro() );
        $this->assertFalse( has_action( 'plugins_loaded', [ wpuf_pro(), 'init_plugin' ] ), 'the older Pro does not boot' );
        $this->assertSame( 10, has_action( 'init', [ VersionGuard::class, 'start_outdated_pro_updater' ] ), 'its updater still starts' );
        $this->assertFalse( VersionGuard::start_outdated_pro_updater(), 'no updater class in the stand-in: nothing breaks' );

        // The notice on WPUF screens.
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $_GET['page'] = 'wpuf-post-forms';

        ob_start();
        ( new VersionGuard() )->pro_update_notice();
        $notice = ob_get_clean();

        $this->assertStringContainsString( 'needs WP User Frontend Pro ' . VersionGuard::REQUIRED_PRO_VERSION . ' or newer', $notice );
        $this->assertStringContainsString( 'Your data is safe', $notice );

        // No forced update: WordPress's own auto-update choice is left alone.
        $guard = new VersionGuard();
        $this->assertFalse( has_filter( 'auto_update_plugin', [ $guard, 'auto_update_pro' ] ) );
        // Auto-updates off for Pro: nothing runs on its own.
        delete_transient( 'wpuf_pro_auto_update' );
        wp_clear_scheduled_hook( 'wp_maybe_auto_update' );
        update_site_option( 'auto_update_plugins', [] );
        $guard->schedule_pro_update();
        $this->assertFalse( wp_next_scheduled( 'wp_maybe_auto_update' ), 'no forced update while auto-updates are off' );

        // Auto-updates on for Pro: WordPress's updater runs soon, once an hour at most.
        add_filter( 'automatic_updater_disabled', '__return_false' );
        add_filter( 'file_mod_allowed', '__return_true' );
        add_filter( 'plugins_auto_update_enabled', '__return_true' );
        update_site_option( 'auto_update_plugins', [ VersionGuard::pro_basename() ] );
        $guard->schedule_pro_update();
        $this->assertNotFalse( wp_next_scheduled( 'wp_maybe_auto_update' ) );
        wp_clear_scheduled_hook( 'wp_maybe_auto_update' );
        $guard->schedule_pro_update();
        $this->assertFalse( wp_next_scheduled( 'wp_maybe_auto_update' ), 'throttled within the hour' );

        unset( $_GET['page'] );

        // Pro's post restriction stays in force while Pro is stopped.
        $members = self::factory()->post->create( [ 'post_content' => 'Members text' ] );
        $paid    = self::factory()->post->create( [ 'post_content' => 'Paid text' ] );
        update_post_meta( $members, '_wpuf_res_display', 'loggedin' );
        update_post_meta( $paid, '_wpuf_res_display', 'subscription' );

        $shown = function ( $post_id ) use ( $guard ) {
            $GLOBALS['post'] = get_post( $post_id );

            return $guard->keep_restricted_content( 'BODY' );
        };

        wp_set_current_user( 0 );
        $this->assertStringContainsString( 'members only', $shown( $members ) );
        $this->assertStringContainsString( 'members only', $shown( $paid ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $this->assertSame( 'BODY', $shown( $members ) );
        $this->assertStringContainsString( 'members only', $shown( $paid ) );

        // A builder save while Pro is stopped keeps Pro's settings it did not post.
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms' ] );
        update_post_meta( $form, 'wpuf_form_settings', [ 'submit_text' => 'Old', 'notification_edit' => 'on', 'notification' => [ 'new' => 'on', 'edit' => 'on' ] ] );

        $kept = wpuf_keep_paused_pro_settings( $form, 'wpuf_form_settings', [ 'submit_text' => 'New', 'notification' => [ 'new' => 'off' ] ] );
        $this->assertSame( 'New', $kept['submit_text'] );
        $this->assertSame( 'on', $kept['notification_edit'] );
        $this->assertSame( [ 'new' => 'off', 'edit' => 'on' ], $kept['notification'] );
    }
}
