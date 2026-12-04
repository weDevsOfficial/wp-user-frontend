<?php
/**
 * Pro data upgrades: routines after Upgrades::SILENT_FROM run on their own and
 * show no "Data Update Required" notice; only a site older than that is asked.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Pro\Upgrade\Upgrades;

class ProSilentUpgradesTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( Upgrades::class ) ) {
            $this->markTestSkipped( 'Pro data upgrades are WP User Frontend Pro.' );
        }
    }

    public function tear_down() {
        delete_option( 'wpuf_pro_version' );
        parent::tear_down();
    }

    public function test_a_site_after_silent_from_is_not_asked_and_catches_up_on_its_own() {
        update_option( 'wpuf_pro_version', '4.2.5' );

        $this->assertFalse( Upgrades::is_upgrade_required(), 'no notice for a 4.2.x site' );

        ( new Upgrades() )->run_silent_updates();

        $this->assertSame( WPUF_PRO_VERSION, get_option( 'wpuf_pro_version' ) );
    }

    public function test_a_site_before_silent_from_still_gets_the_notice() {
        update_option( 'wpuf_pro_version', '4.1.0' );

        $this->assertTrue( Upgrades::is_upgrade_required() );

        ( new Upgrades() )->run_silent_updates();

        $this->assertSame( '4.1.0', get_option( 'wpuf_pro_version' ), 'the old migrations wait for the admin' );
    }
}
