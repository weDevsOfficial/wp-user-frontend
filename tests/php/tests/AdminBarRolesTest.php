<?php
/**
 * "Show Admin Bar" follows every role of the user, in both UIs
 * (wp-user-frontend#2087).
 *
 * @package WP_User_Frontend
 */

class AdminBarRolesTest extends WP_UnitTestCase {

    /** Both UIs' handlers, built without their hooks. */
    private function handlers() {
        return [
            'new'     => ( new ReflectionClass( \WeDevs\Wpuf\Frontend::class ) )->newInstanceWithoutConstructor(),
            'classic' => ( new ReflectionClass( \WeDevs\Wpuf\Legacy\Frontend\Frontend::class ) )->newInstanceWithoutConstructor(),
        ];
    }

    private function shown_for( $user_id ) {
        wp_set_current_user( $user_id );
        $out = [];

        foreach ( $this->handlers() as $ui => $handler ) {
            $out[ $ui ] = $handler->show_admin_bar( true );
        }

        return $out;
    }

    public function set_up() {
        parent::set_up();
        update_option( 'wpuf_general', [ 'show_admin_bar' => [ 'administrator', 'editor' ] ] );
    }

    public function test_a_user_with_no_role_does_not_see_the_admin_bar() {
        $user = self::factory()->user->create( [ 'role' => '' ] );
        $this->assertSame( [ 'new' => false, 'classic' => false ], $this->shown_for( $user ) );
    }

    public function test_a_selected_role_that_is_not_the_first_still_shows_it() {
        $user = new WP_User( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
        $user->add_role( 'editor' );
        $this->assertSame( [ 'new' => true, 'classic' => true ], $this->shown_for( $user->ID ) );
    }

    public function test_selected_and_unselected_roles() {
        $this->assertSame( [ 'new' => true, 'classic' => true ], $this->shown_for( self::factory()->user->create( [ 'role' => 'editor' ] ) ) );
        $this->assertSame( [ 'new' => false, 'classic' => false ], $this->shown_for( self::factory()->user->create( [ 'role' => 'subscriber' ] ) ) );
    }

    public function test_unsaved_setting_matches_the_screen_default_and_empty_is_no_fatal() {
        $subscriber = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $author     = self::factory()->user->create( [ 'role' => 'author' ] );

        delete_option( 'wpuf_general' );
        $this->assertSame( [ 'new' => false, 'classic' => false ], $this->shown_for( $subscriber ), 'Subscriber is not in the default' );
        $this->assertSame( [ 'new' => true, 'classic' => true ], $this->shown_for( $author ) );

        update_option( 'wpuf_general', [ 'show_admin_bar' => '' ] );
        $this->assertSame( [ 'new' => false, 'classic' => false ], $this->shown_for( $author ), 'nothing selected' );
    }

    public function test_logged_out_never_sees_it() {
        wp_set_current_user( 0 );

        foreach ( $this->handlers() as $handler ) {
            $this->assertFalse( $handler->show_admin_bar( true ) );
        }
    }

    /**
     * Same bug class in Pro's User Directory: a profile field's role rules use
     * every role of the viewer and of the profile owner, and a signed-in user
     * without a role is no guest.
     */
    public function test_directory_field_roles_use_every_role() {
        $file = defined( 'WPUF_PRO_ROOT' ) ? WPUF_PRO_ROOT . '/modules/user-directory/includes/ShortCode.php' : '';

        if ( ! class_exists( '\WPUF\UserDirectory\ShortCode' ) && $file && file_exists( $file ) ) {
            require_once $file;
        }

        if ( ! class_exists( '\WPUF\UserDirectory\ShortCode' ) ) {
            $this->markTestSkipped( 'Pro User Directory not available.' );
        }

        $see = [ '\WPUF\UserDirectory\ShortCode', 'can_user_see_field' ];

        $editors_only = [ 'viewer_role' => [ 'editor' ] ];
        $this->assertTrue( $see( '', $editors_only, [ 'subscriber', 'editor' ] ), 'second role allowed' );
        $this->assertFalse( $see( '', $editors_only, [ 'subscriber' ] ) );
        $this->assertTrue( $see( '', $editors_only, 'editor' ), 'one role string still works' );

        $logged_in = [ 'viewer_role' => [ 'logged_in' ] ];
        $this->assertTrue( $see( '', $logged_in, [] ), 'signed in without a role' );
        $this->assertFalse( $see( '', $logged_in, 'guest' ) );

        $vendor_profiles = [ 'profile_user_role' => [ 'author' ] ];
        $this->assertTrue( $see( [ 'subscriber', 'author' ], $vendor_profiles, 'guest' ) );
        $this->assertFalse( $see( [ 'subscriber' ], $vendor_profiles, 'guest' ) );
    }
}
