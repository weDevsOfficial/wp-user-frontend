<?php
/**
 * A site on the classic UI runs develop's copy of a module; switching a module
 * on or off uses the copy the site runs (wpuf-pro#2099: loading the other one
 * declared its classes twice and locked wp-admin). Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProClassicModulesTest extends WP_UnitTestCase {

    /** No other test loads this module, so the classic copy can be loaded here. */
    const MODULE = 'getresponse/getresponse.php';

    public function set_up() {
        parent::set_up();

        if ( ! function_exists( 'wpuf_pro_activate_module' ) ) {
            $this->markTestSkipped( 'Needs wpuf-pro (WPUF_TESTS_WITH_PRO=1).' );
        }
    }

    private function ui( $ui ) {
        update_option( 'wpuf_general', [ 'admin_ui' => $ui ] );
    }

    public function test_each_ui_has_its_copy_of_a_module() {
        $copies = array_map(
            function ( $file ) {
                return basename( dirname( $file ) ) . '/' . basename( $file );
            },
            glob( WPUF_PRO_INCLUDES . '/Legacy/modules/*/*.php' )
        );
        $modules = array_intersect( $copies, array_keys( wpuf_pro_get_modules() ) );
        $this->assertCount( 12, $modules );

        foreach ( $modules as $module ) {
            $this->ui( 'classic' );
            $this->assertSame( WPUF_PRO_INCLUDES . '/Legacy/modules/' . $module, wpuf_pro_module_path( $module ) );
            $this->ui( 'new' );
            $this->assertSame( WPUF_PRO_MODULES . '/' . $module, wpuf_pro_module_path( $module ) );
        }

        $this->ui( 'classic' );
        $this->assertSame( WPUF_PRO_MODULES . '/sms-notification/wpuf-sms.php', wpuf_pro_module_path( 'sms-notification/wpuf-sms.php' ), 'no classic copy' );
    }

    public function test_a_module_is_switched_on_and_off_on_the_classic_ui() {
        $this->ui( 'classic' );
        update_option( wpuf_pro_active_module_key(), [] );
        $hook = plugin_basename( WPUF_PRO_MODULES . '/' . self::MODULE );

        $this->assertNull( wpuf_pro_activate_module( self::MODULE ) );
        $this->assertTrue( wpuf_pro_is_module_active( self::MODULE ) );

        ( new ReflectionClass( \WeDevs\Wpuf\Pro\Admin\Feature_Lock::class ) )->newInstanceWithoutConstructor()->deactive_modules();
        $this->assertFalse( wpuf_pro_is_module_active( self::MODULE ), 'off without a license' );

        $this->assertContains( WPUF_PRO_INCLUDES . '/Legacy/modules/' . self::MODULE, get_included_files() );
        $this->assertNotContains( WPUF_PRO_MODULES . '/' . self::MODULE, get_included_files() );
        $this->assertSame( [ 1, 1 ], [ did_action( "wpuf_activate_$hook" ), did_action( "wpuf_deactivate_$hook" ) ], 'add-ons still hear about it by its usual name' );
    }
}
