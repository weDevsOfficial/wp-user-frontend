<?php
/**
 * Pro's User Directory module without its vendor/ folder: off, and an administrator is told why.
 * Runs with WPUF_TESTS_WITH_PRO=1.
 *
 * @package WP_User_Frontend
 */

class ProUserDirectoryVendorNoticeTest extends WP_UnitTestCase {

    public function test_an_administrator_is_told_that_the_module_is_incomplete() {
        if ( ! defined( 'WPUF_PRO_ROOT' ) ) {
            $this->markTestSkipped( 'Pro is not loaded (set WPUF_TESTS_WITH_PRO=1).' );
        }

        // Only the part of the module file that loads its libraries, in a folder without them.
        $code = file_get_contents( WPUF_PRO_ROOT . '/modules/user-directory/userlisting.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        $dir  = get_temp_dir() . 'ud-' . wp_generate_password( 8, false );
        wp_mkdir_p( $dir );
        file_put_contents( $dir . '/part.php', substr( $code, 0, strpos( $code, '/**' . "\n" . ' * User Listing class' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        remove_all_actions( 'admin_notices' );
        require $dir . '/part.php';
        wp_delete_file( $dir . '/part.php' );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
        $this->assertSame( '', get_echo( 'do_action', [ 'admin_notices' ] ) );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        $this->assertStringContainsString( 'vendor', get_echo( 'do_action', [ 'admin_notices' ] ) );
    }
}
