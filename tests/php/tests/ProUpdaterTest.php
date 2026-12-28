<?php
/**
 * Pro's Appsero updates, through the hooks Pro registers when it starts outside wp-admin: a release
 * that requires a newer free plugin is not offered before that free plugin is there.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Admin\Appsero\Update_Hold;
use WeDevs\Wpuf\Pro\Admin\Appsero\Updater;

class ProUpdaterTest extends WP_UnitTestCase {

    private $pro = '';

    private $release = [];

    private $asked = 0;

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( Update_Hold::class ) ) {
            $this->markTestSkipped( 'Needs WPUF_TESTS_WITH_PRO=1.' );
        }

        $this->pro     = plugin_basename( WPUF_PRO_FILE );
        $this->release = [
            'name'             => 'WP User Frontend Pro',
            'slug'             => 'wpuf-pro',
            'new_version'      => '99.1.0',
            'package'          => 'https://api.appsero.com/pro.zip',
            'required_plugins' => [ 'wp-user-frontend' => '99.1.0' ],
        ];

        // The updater starts once per request; every test is a new one.
        $started = new ReflectionProperty( Updater::class, 'instance' );
        $started->setAccessible( true );
        $started->setValue( null, null );

        add_filter( 'pre_http_request', [ $this, 'answer' ], 10, 3 );
        $this->free( '99.0.0' );
    }

    /**
     * Appsero's and wp.org's answers.
     */
    public function answer( $response, $args, $url ) {
        $body = [ 'plugins' => [], 'no_update' => [], 'translations' => [] ];

        if ( false !== strpos( $url, 'appsero.com' ) ) {
            ++$this->asked;

            if ( ! $this->release ) {
                return new WP_Error( 'http_request_failed', 'Appsero is down' );
            }

            $body = $this->release;
        }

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
     * WordPress's fresh update check, read back as the auto-updater and WP-CLI read it.
     */
    private function updates() {
        delete_site_transient( 'update_plugins' );
        set_site_transient( 'update_plugins', new stdClass() );

        return get_site_transient( 'update_plugins' );
    }

    private function is_offered() {
        return isset( $this->updates()->response[ $this->pro ] );
    }

    public function test_a_background_update_waits_for_the_free_version_it_requires() {
        $this->assertFalse( is_admin(), 'a background auto-update is not wp-admin' );

        $updates = $this->updates();
        $this->assertArrayNotHasKey( $this->pro, $updates->response ?? [] );
        $this->assertArrayHasKey( $this->pro, $updates->no_update, 'keeps its auto-update switch' );

        // Free is updated: the same stored list offers Pro now.
        $this->free( '99.1.0' );
        $this->assertSame( '99.1.0', get_site_transient( 'update_plugins' )->response[ $this->pro ]->new_version );
    }

    public function test_an_update_offered_earlier_waits_once_free_is_switched_off_or_gone() {
        $this->free( '99.1.0' );
        $this->assertTrue( $this->is_offered() );

        $this->free( '99.1.0', false );
        $this->assertArrayNotHasKey( $this->pro, get_site_transient( 'update_plugins' )->response );

        $this->free( '' );
        $this->assertArrayNotHasKey( $this->pro, get_site_transient( 'update_plugins' )->response );
    }

    public function test_the_hold_needs_nothing_of_the_free_plugin() {
        // Pro's constructor starts it, before Pro knows whether free is there.
        $source = file_get_contents( WPUF_PRO_FILE );
        $start  = strpos( $source, 'public function __construct()' );

        $this->assertStringContainsString( 'Update_Hold(', substr( $source, $start, strpos( $source, 'public function localization_setup' ) - $start ) );
        $this->assertStringNotContainsString( 'Wpuf\Lib', file_get_contents( ( new ReflectionClass( Update_Hold::class ) )->getFileName() ) );
    }

    /**
     * @dataProvider typed_entries
     */
    public function test_entries_typed_by_hand_in_appsero( $required, $offered_before, $offered_after ) {
        $this->release['required_plugins'] = $required;
        $this->assertSame( $offered_before, $this->is_offered(), 'free 99.0.0' );

        $this->free( '99.1.0' );
        $this->assertSame( $offered_after, $this->is_offered(), 'free 99.1.0' );
    }

    public function typed_entries() {
        return [
            'v before the version'  => [ [ 'wp-user-frontend' => 'v99.1.0' ], false, true ],
            'spaces'                => [ [ ' wp-user-frontend ' => ' 99.1.0 ' ], false, true ],
            'plugin file, capitals' => [ [ 'WP-User-Frontend/wpuf.php' => '99.1.0' ], false, true ],
            'no version'            => [ [ 'wp-user-frontend' => '' ], true, true ],
            'unknown plugin'        => [ [ 'not-installed' => '1.0' ], false, false ],
            'empty list'            => [ [], true, true ],
            'null'                  => [ null, true, true ],
            'empty text'            => [ '', true, true ],
            'false'                 => [ false, true, true ],
            'version is a list'     => [ [ 'wp-user-frontend' => [ '99.1.0' ] ], true, true ],
            'list of objects'       => [ [ [ 'slug' => 'wp-user-frontend', 'version' => '99.1.0' ] ], true, true ],
        ];
    }

    public function test_an_update_without_a_package_is_not_auto_updated() {
        $this->release['required_plugins'] = [];
        $this->assertObjectNotHasProperty( 'disable_autoupdate', $this->updates()->response[ $this->pro ] );

        $this->release['package'] = '';
        $this->assertTrue( $this->updates()->response[ $this->pro ]->disable_autoupdate );
    }

    public function test_a_failed_check_waits_an_hour_unless_someone_asks_for_a_fresh_one() {
        $release       = $this->release;
        $this->release = [];
        $this->free( '99.1.0' );

        $this->updates();
        set_site_transient( 'update_plugins', new stdClass() );
        $this->assertSame( 1, $this->asked, 'WordPress checking again on its own does not wait for Appsero' );

        // "Update now" of free and Pro drops the list first.
        $this->release = $release;
        $this->assertTrue( $this->is_offered() );
    }

    public function test_the_plugins_screen_says_what_the_update_waits_for() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        grant_super_admin( get_current_user_id() );
        set_current_screen( 'plugins' );
        $this->updates();

        $row = get_echo( 'do_action', [ 'after_plugin_row_' . $this->pro, $this->pro, [], 'active' ] );
        $this->assertStringContainsString( 'WP User Frontend Pro 99.1.0 is available. Update WP User Frontend to 99.1.0 or newer first. This site has 99.0.0.', $row );

        $this->free( '99.1.0' );
        get_site_transient( 'update_plugins' );
        $this->assertSame( '', get_echo( 'do_action', [ 'after_plugin_row_' . $this->pro, $this->pro, [], 'active' ] ) );
    }
}
