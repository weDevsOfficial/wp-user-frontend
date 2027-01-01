<?php
/**
 * Modules screen: installing / activating the plugin a module needs only
 * touches the listed plugins and needs the plugin capabilities.
 *
 * @package WP_User_Frontend
 */

/**
 * Module plugin installer tests (Pro).
 */
class ProModulePluginInstallerTest extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();

        if ( ! class_exists( '\WeDevs\Wpuf\Pro\Platform\Modules\PluginInstaller' ) ) {
            $this->markTestSkipped( 'WPUF Pro is not loaded.' );
        }
    }

    private function installer() {
        return new \WeDevs\Wpuf\Pro\Platform\Modules\PluginInstaller();
    }

    public function test_only_listed_modules_have_a_plugin_and_pmpro_is_never_installed_from_wporg() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        $this->assertNull( $this->installer()->state( 'zapier/zapier.php' ) );

        $pmpro = $this->installer()->state( 'pmpro/wpuf-pmpro.php' );
        $this->assertFalse( $pmpro['canInstall'], 'closed on WordPress.org' );
        $this->assertStringStartsWith( 'https://www.paidmembershipspro.com/', $pmpro['url'] );
        $this->assertSame( 'wpuf_module_plugin_unknown', $this->installer()->install( 'zapier/zapier.php' )->get_error_code() );
    }

    public function test_a_user_without_the_plugin_capabilities_cannot_install_or_activate() {
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

        $state = $this->installer()->state( 'mailpoet/wpuf-mailpoet.php' );
        $this->assertFalse( $state['canInstall'] );
        $this->assertFalse( $state['canActivate'] );

        if ( ! $state['installed'] ) {
            $this->assertSame( 'wpuf_module_plugin_install_forbidden', $this->installer()->install( 'mailpoet/wpuf-mailpoet.php' )->get_error_code() );
        }
    }

    public function test_route_refuses_a_module_outside_the_list() {
        do_action( 'rest_api_init' );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        $request = new WP_REST_Request( 'POST', '/wpuf/v1/admin/modules/plugin' );
        $request->set_body_params( [ 'module' => 'zapier/zapier.php', 'step' => 'install' ] );

        $this->assertSame( 400, rest_do_request( $request )->get_status() );
    }
}
