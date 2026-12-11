<?php
/**
 * 5.0.0 pre-release fixes (wpuf-pro#1994): a payment is granted once, a
 * captcha solved on another host is refused, the wp-login.php reCAPTCHA is
 * required, a member cannot cancel another member's subscription in the
 * classic UI, and the entry limit counts every post of the form.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Free\Simple_Login;
use WeDevs\Wpuf\Frontend\Payment;

class PreReleaseFixesTest extends WP_UnitTestCase {

    private $received = 0;

    public function set_up() {
        parent::set_up();

        ( new \WeDevs\Wpuf\Installer() )->create_tables();

        $this->received = 0;
        add_action( 'wpuf_payment_received', [ $this, 'count_received' ], 1 );
    }

    public function tear_down() {
        remove_action( 'wpuf_payment_received', [ $this, 'count_received' ], 1 );
        remove_all_actions( 'wpuf_cancel_payment_zzfix' );
        $GLOBALS['pagenow'] = 'index.php';
        $_POST              = [];
        $_REQUEST           = [];
        parent::tear_down();
    }

    public function count_received() {
        $this->received++;
    }

    private function payment( $user_id ) {
        return [
            'user_id'        => $user_id,
            'status'         => 'completed',
            'subtotal'       => 10,
            'tax'            => 0,
            'cost'           => 10,
            'post_id'        => 0,
            'pack_id'        => 0,
            'payer_first_name' => 'Zz',
            'payer_last_name'  => 'Fix',
            'payer_email'    => 'zzfix@example.com',
            'payment_type'   => 'Test',
            'created'        => current_time( 'mysql' ),
        ];
    }

    private function rows( $user_id ) {
        global $wpdb;

        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wpuf_transaction WHERE user_id = %d", $user_id ) );
    }

    /**
     * wpuf-pro#2010
     */
    public function test_payment_with_an_id_is_recorded_and_granted_once() {
        $user = self::factory()->user->create();
        $data = $this->payment( $user ) + [ 'transaction_id' => 'ZZFIX-1' ];

        Payment::insert_payment( $data, 'ZZFIX-1' );
        Payment::insert_payment( $data, 'ZZFIX-1' );

        $this->assertSame( 1, $this->rows( $user ) );
        $this->assertSame( 1, $this->received );
    }

    /**
     * wpuf-pro#2010: a pack given from the user profile has no id and is always a new grant.
     */
    public function test_payment_without_an_id_is_always_new() {
        $user = self::factory()->user->create();

        Payment::insert_payment( $this->payment( $user ) + [ 'transaction_id' => '' ], 0 );
        Payment::insert_payment( $this->payment( $user ) + [ 'transaction_id' => '' ], 0 );

        $this->assertSame( 2, $this->rows( $user ) );
        $this->assertSame( 2, $this->received );
    }

    /**
     * wpuf-pro#2008
     */
    public function test_captcha_hostname_must_be_this_site() {
        $host = wp_parse_url( home_url(), PHP_URL_HOST );

        $this->assertTrue( wpuf_captcha_hostname_matches( [ 'success' => true, 'hostname' => $host ] ) );
        $this->assertTrue( wpuf_captcha_hostname_matches( [ 'success' => true, 'hostname' => strtoupper( $host ) ] ) );
        $this->assertFalse( wpuf_captcha_hostname_matches( [ 'success' => true, 'hostname' => 'other.example' ] ) );
        $this->assertFalse( wpuf_captcha_hostname_matches( [ 'success' => true ] ) );

        $extra = function ( $hosts ) {
            $hosts[] = 'other.example';

            return $hosts;
        };
        add_filter( 'wpuf_captcha_allowed_hostnames', $extra );
        $this->assertTrue( wpuf_captcha_hostname_matches( [ 'success' => true, 'hostname' => 'other.example' ] ) );
        remove_filter( 'wpuf_captcha_allowed_hostnames', $extra );
    }

    /**
     * wpuf-pro#1998
     */
    public function test_wp_login_recaptcha_is_required_while_on() {
        update_option( 'wpuf_profile', [ 'login_form_recaptcha' => 'on' ] );
        update_option(
            'wpuf_general',
            [
                'recaptcha_public'  => 'zzfix-public',
                'recaptcha_private' => 'zzfix-private',
            ]
        );

        $user               = get_user_by( 'id', self::factory()->user->create() );
        $GLOBALS['pagenow'] = 'wp-login.php';
        $_POST              = [ 'wpuf_login' => '1' ];
        $_REQUEST           = $_POST;

        $this->assertWPError( Simple_Login::check_wp_login_recaptcha( $user ), 'a posted wpuf_login does not skip the check' );

        Simple_Login::$form_sign_in = true;
        $this->assertSame( $user, Simple_Login::check_wp_login_recaptcha( $user ), 'a WPUF form checked its own captcha' );
        Simple_Login::$form_sign_in = false;

        add_filter( 'wpuf_wp_login_recaptcha_required', '__return_false' );
        $this->assertSame( $user, Simple_Login::check_wp_login_recaptcha( $user ), 'a site can turn the requirement off' );
        remove_filter( 'wpuf_wp_login_recaptcha_required', '__return_false' );

        $form = wp_login_form( [ 'echo' => false ] );
        $this->assertStringContainsString( 'g-recaptcha', $form, "core's wp_login_form() carries the widget" );

        $GLOBALS['pagenow'] = 'xmlrpc.php';
        $this->assertSame( $user, Simple_Login::check_wp_login_recaptcha( $user ), 'other logins never showed it' );

        $GLOBALS['pagenow'] = 'wp-login.php';
        update_option( 'wpuf_profile', [ 'login_form_recaptcha' => 'off' ] );
        $this->assertSame( $user, Simple_Login::check_wp_login_recaptcha( $user ), 'setting off' );
    }

    /**
     * wpuf-pro#1997
     */
    public function test_classic_cancel_is_for_the_owner_or_an_admin() {
        $fired = 0;
        add_action(
            'wpuf_cancel_payment_zzfix',
            function () use ( &$fired ) {
                $fired++;
            }
        );

        $member = self::factory()->user->create();
        $other  = self::factory()->user->create();
        $admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
        $cancel = function ( $as, $for ) {
            wp_set_current_user( $as );
            $_POST = [
                'wpuf_payment_cancel'        => wp_create_nonce( 'wpuf_cancel_pay' ),
                'wpuf_payment_cancel_submit' => '1',
                'action'                     => 'wpuf_cancel_pay',
                'user_id'                    => $for,
                'gateway'                    => 'zzfix',
            ];
            ( new ReflectionClass( \WeDevs\Wpuf\Legacy\Frontend\Payment::class ) )->newInstanceWithoutConstructor()->handle_cancel_payment();
        };

        $cancel( $other, $member );
        $this->assertSame( 0, $fired, 'another member cannot cancel' );

        $cancel( $member, $member );
        $this->assertSame( 1, $fired, 'the owner can' );

        $cancel( $admin, $member );
        $this->assertSame( 2, $fired, 'an admin can' );
    }

    /**
     * wpuf-pro#2020
     */
    public function test_form_posts_count_is_not_capped_at_five() {
        $form = self::factory()->post->create( [ 'post_type' => 'wpuf_forms' ] );
        update_post_meta( $form, 'wpuf_form_settings', [ 'post_type' => 'post' ] );

        foreach ( range( 1, 7 ) as $i ) {
            $post = self::factory()->post->create( [ 'post_status' => 'publish' ] );
            update_post_meta( $post, '_wpuf_form_id', $form );
        }

        $this->assertSame( 7, wpuf_form_posts_count( $form ) );
        $this->assertCount( 7, wpuf_posts_submitted_by( $form ) );

        foreach ( [ 'pending', 'draft', 'trash' ] as $status ) {
            $post = self::factory()->post->create( [ 'post_status' => $status ] );
            update_post_meta( $post, '_wpuf_form_id', $form );
        }

        $this->assertSame( 8, wpuf_form_posts_count( $form ), 'a pending post counts; a draft or a trashed post does not' );
    }

    /**
     * wpuf-pro#2014: one request handles a PayPal webhook event.
     */
    public function test_paypal_webhook_event_is_claimed_once() {
        $paypal = new \WeDevs\Wpuf\Lib\Gateway\Paypal();
        $claim  = new ReflectionMethod( $paypal, 'claim_event' );
        $claim->setAccessible( true );
        $key = 'wpuf_paypal_event_' . md5( 'zzfix-event' );

        $this->assertTrue( $claim->invoke( $paypal, $key ) );
        $this->assertFalse( $claim->invoke( $paypal, $key ), 'a second delivery of the same event is skipped' );

        delete_option( $key );
        $this->assertTrue( $claim->invoke( $paypal, $key ), 'a released claim (failed handler) can run again' );
    }

    /**
     * A one-time PayPal order keeps this site's key when it has tax and a coupon:
     * the amounts are rounded, so float noise does not push custom_id past 127 characters (wpuf-pro#2011).
     */
    public function test_paypal_one_time_custom_id_keeps_the_site_key() {
        $paypal = new \WeDevs\Wpuf\Lib\Gateway\Paypal();
        $build  = new \ReflectionMethod( $paypal, 'one_time_custom_id' );
        $build->setAccessible( true );

        $json = $build->invoke(
            $paypal,
            [
                'type'        => 'pack',
                'user_id'     => 1234,
                'coupon_id'   => 56,
                'item_number' => 789,
                'subtotal'    => round( 0.1 + 0.2 + 19.99, 2 ),
                'tax'         => round( 20.29 * 7.25 / 100, 2 ),
                'discount'    => round( 0.1 + 0.2, 2 ),
            ]
        );

        $this->assertLessThanOrEqual( 127, strlen( $json ) );
        $this->assertArrayHasKey( 's', json_decode( $json, true ) );
    }

    /**
     * A transaction table left by an older install gets the 4.3.9 columns back on activation;
     * without them every payment insert failed silently while the pack was still granted.
     */
    public function test_installer_adds_missing_transaction_columns() {
        global $wpdb;

        $table = $wpdb->prefix . 'wpuf_transaction';
        ( new \WeDevs\Wpuf\Installer() )->create_tables();
        $wpdb->query( "ALTER TABLE {$table} DROP COLUMN `discount`, DROP COLUMN `coupon_id`" ); // phpcs:ignore WordPress.DB
        $this->assertNotContains( 'discount', $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ) ); // phpcs:ignore WordPress.DB

        ( new \WeDevs\Wpuf\Installer() )->create_tables();

        $columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ); // phpcs:ignore WordPress.DB
        $this->assertContains( 'discount', $columns );
        $this->assertContains( 'coupon_id', $columns );
    }

    /**
     * Like WooCommerce: the schema is synced once per version even without activation, and an
     * upgrade a site skipped (4.3.5 straight to a later release) is still offered.
     */
    public function test_upgrades_sync_schema_and_offer_skipped_upgrades() {
        global $wpdb;

        $table    = $wpdb->prefix . 'wpuf_transaction';
        $upgrades = new \WeDevs\Wpuf\Admin\Upgrades();
        $before   = get_option( 'wpuf_version' );

        ( new \WeDevs\Wpuf\Installer() )->create_tables();
        $wpdb->query( "ALTER TABLE {$table} DROP COLUMN `discount`, DROP COLUMN `coupon_id`" ); // phpcs:ignore WordPress.DB
        delete_option( 'wpuf_db_schema_version' );

        \WeDevs\Wpuf\Admin\Upgrades::maybe_sync_schema();

        $columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ); // phpcs:ignore WordPress.DB
        $this->assertContains( 'discount', $columns, 'a file-replacement update gets the missing columns' );
        $this->assertSame( WPUF_VERSION, get_option( 'wpuf_db_schema_version' ) );

        update_option( 'wpuf_version', '4.3.5' );
        $this->assertTrue( $upgrades->needs_update(), 'the skipped 4.3.9 upgrade is offered' );

        update_option( 'wpuf_version', '99.0.0' );
        $this->assertFalse( $upgrades->needs_update() );

        update_option( 'wpuf_version', $before );
        remove_action( 'admin_notices', [ $upgrades, 'show_upgrade_notice' ] );
        remove_action( 'admin_init', [ $upgrades, 'perform_updates' ] );
    }
}
