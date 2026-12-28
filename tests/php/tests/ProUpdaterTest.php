<?php
/**
 * Pro's Appsero updater: a release that requires a newer free plugin is not offered before that
 * free plugin is there. Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Lib\Appsero\Client;
use WeDevs\Wpuf\Pro\Admin\Appsero\Updater;

class ProUpdaterTest extends WP_UnitTestCase {

    const PRO = 'wpuf-pro-test/wpuf-pro.php';

    private $release = [];

    private $asked = 0;

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( Updater::class ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $this->release = [
            'name'             => 'WP User Frontend Pro',
            'slug'             => 'wpuf-pro-test',
            'new_version'      => '5.1.0',
            'package'          => 'https://api.appsero.com/pro.zip',
            'required_plugins' => [ 'wp-user-frontend' => '5.1.0' ],
        ];

        add_filter( 'pre_http_request', [ $this, 'answer' ], 10, 3 );
        $this->free( '5.0.0' );

        $client                  = new Client( 'test-hash', 'WPUF Pro', WPUF_PRO_FILE );
        $client->type            = 'plugin';
        $client->slug            = 'wpuf-pro-test';
        $client->basename        = self::PRO;
        $client->project_version = '5.0.0';

        new Updater( $client );
    }

    /**
     * Appsero's and wp.org's answers.
     */
    public function answer( $response, $args, $url ) {
        if ( false !== strpos( $url, 'appsero.com' ) ) {
            ++$this->asked;

            if ( ! $this->release ) {
                return new WP_Error( 'http_request_failed', 'Appsero is down' );
            }
        }

        $body = false !== strpos( $url, 'appsero.com' ) ? $this->release : [ 'plugins' => [], 'no_update' => [], 'translations' => [] ];

        return [ 'response' => [ 'code' => 200 ], 'body' => wp_json_encode( $body ), 'headers' => [], 'cookies' => [] ];
    }

    /**
     * The installed free plugin.
     */
    private function free( $version, $active = true ) {
        $file = \WeDevs\Wpuf\Pro\Platform_Guard::free_basename();

        wp_cache_set( 'plugins', [ '' => $version ? [ $file => [ 'Name' => 'WP User Frontend', 'Version' => $version ] ] : [] ], 'plugins' );
        update_option( 'active_plugins', $active ? [ $file ] : [] );
    }

    /**
     * What WordPress's own update check stores, read back as the auto-updater and WP-CLI read it.
     */
    private function updates() {
        delete_transient( 'appsero_' . md5( 'wpuf-pro-test' ) . '_version_info' );
        set_site_transient( 'update_plugins', new stdClass() );

        return get_site_transient( 'update_plugins' );
    }

    public function test_the_update_waits_for_the_free_version_it_requires() {
        $this->assertFalse( is_admin(), 'a background auto-update is not wp-admin' );

        $updates = $this->updates();
        $this->assertArrayNotHasKey( self::PRO, $updates->response ?? [] );
        $this->assertArrayHasKey( self::PRO, $updates->no_update, 'keeps its auto-update switch' );

        // Free is updated: the same stored list offers Pro now.
        $this->free( '5.1.0' );
        $this->assertSame( '5.1.0', get_site_transient( 'update_plugins' )->response[ self::PRO ]->new_version );
    }

    public function test_the_update_waits_for_a_missing_or_inactive_free_plugin() {
        $this->free( '' );
        $this->assertArrayNotHasKey( self::PRO, $this->updates()->response ?? [] );

        $this->free( '5.1.0', false );
        $this->assertArrayNotHasKey( self::PRO, $this->updates()->response ?? [] );
    }

    public function test_a_release_without_required_plugins_is_offered() {
        foreach ( [ [], null ] as $required ) {
            $this->release['required_plugins'] = $required;
            $this->assertArrayHasKey( self::PRO, $this->updates()->response );
        }

        unset( $this->release['required_plugins'] );
        $update = $this->updates()->response[ self::PRO ];
        $this->assertSame( 'https://api.appsero.com/pro.zip', $update->package );
        $this->assertObjectNotHasProperty( 'disable_autoupdate', $update );
    }

    public function test_a_failed_check_is_not_repeated_for_an_hour() {
        $this->release = [];
        $this->updates();
        $this->updates();

        $this->assertSame( 1, $this->asked );
    }

    public function test_an_update_without_a_package_is_not_auto_updated() {
        $this->release['required_plugins'] = [];
        $this->release['package']          = '';

        $this->assertTrue( $this->updates()->response[ self::PRO ]->disable_autoupdate );
    }

    public function test_the_plugins_screen_says_what_the_update_waits_for() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        grant_super_admin( get_current_user_id() );
        set_current_screen( 'plugins' );
        $this->updates();

        $row = get_echo( 'do_action', [ 'after_plugin_row_' . self::PRO, self::PRO, [], 'active' ] );
        $this->assertStringContainsString( 'WP User Frontend Pro 5.1.0 is available. Update WP User Frontend to 5.1.0 or newer first. This site has 5.0.0.', $row );

        $this->free( '5.1.0' );
        get_site_transient( 'update_plugins' );
        $this->assertSame( '', get_echo( 'do_action', [ 'after_plugin_row_' . self::PRO, self::PRO, [], 'active' ] ) );
    }
}
