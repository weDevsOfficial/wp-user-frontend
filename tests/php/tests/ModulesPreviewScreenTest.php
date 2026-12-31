<?php
/**
 * User Frontend > Modules without Pro is the admin app route `#/modules`
 * (Admin\Screens\ModulesPreview): its route, the data it hands the app, and
 * that the classic page and its assets are gone.
 *
 * @package WP_User_Frontend
 */

use WeDevs\Wpuf\Admin\Screens\ModulesPreview;

class ModulesPreviewScreenTest extends WP_UnitTestCase {

    public function test_the_route_opens_from_the_old_page() {
        $screen = new ModulesPreview();
        $routes = $screen->app_routes();

        $this->assertSame( 'wpuf-modules', $screen->slug() );
        $this->assertSame( '/modules', $screen->app_route_for_request() );
        $this->assertSame( '/modules', $routes[0]['path'] );
        $this->assertSame( 'modules-preview', $routes[0]['app'] );
    }

    public function test_the_app_gets_the_free_and_pro_modules() {
        if ( ! isset( wpuf()->free_loader ) ) {
            $this->markTestSkipped( 'The free loader runs only without Pro.' );
        }

        $data = ( new ModulesPreview() )->app_globals()['wpufModulesPreview'];

        $this->assertSame( 'user_directory', $data['free'][0]['id'] );
        $this->assertIsBool( $data['free'][0]['active'] );
        $this->assertStringContainsString( '/images/modules/', $data['free'][0]['thumbnail'] );
        $this->assertGreaterThan( 10, count( $data['pro'] ) );
        $this->assertNotEmpty( $data['upgradeUrl'] );
        $this->assertStringNotContainsString( '&amp;', $data['upgradeUrl'] );
    }

    /**
     * The free page previews every Pro module with Pro's own name, text, link and picture. User Directory is a free module there.
     */
    public function test_the_preview_says_what_pro_says() {
        if ( ! function_exists( 'wpuf_pro_get_modules' ) ) {
            $this->markTestSkipped( 'WPUF Pro is not loaded.' );
        }

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

        $preview = ( new ReflectionClass( \WeDevs\Wpuf\Free\Modules_Preview::class ) )->newInstanceWithoutConstructor()->pro_modules_info();
        $free    = [];
        $pro     = [];

        foreach ( $preview as $id => $module ) {
            $free[ $id ] = [ $module['name'], $module['description'], $module['plugin_uri'], $module['thumbnail'] ];
            $this->assertFileExists( WPUF_ROOT . '/assets/images/modules/' . $module['thumbnail'] );
        }

        foreach ( rest_do_request( new WP_REST_Request( 'GET', '/wpuf/v1/admin/modules' ) )->get_data()['items'] as $module ) {
            $pro[ $module['id'] ] = [ $module['name'], $module['description'], $module['docs'], basename( $module['thumbnail'] ) ];
        }

        unset( $pro['user-directory/userlisting.php'] );
        ksort( $free );
        ksort( $pro );

        $this->assertSame( $pro, $free );
    }
}
